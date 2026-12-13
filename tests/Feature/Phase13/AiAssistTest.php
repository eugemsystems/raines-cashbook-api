<?php

use App\Models\AiUsage;
use App\Models\Book;
use App\Models\Business;
use App\Models\Category;
use App\Models\Entry;
use App\Models\EntryRule;
use App\Models\EntrySuggestion;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\Ai\AiGateway;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\EntryService;
use App\Services\Coach\CoachModel;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
    Cache::flush();
});

/** Plays back scripted tool answers and remembers what it was shown. */
class P13FakeModel implements CoachModel
{
    /** @var list<array<string, mixed>> */
    public array $seen = [];

    /** @param list<array<string, mixed>|Throwable> $script each: the `submit` input, or an exception to throw */
    public function __construct(public array $script) {}

    public function complete(string $system, array $messages, array $tools, int $maxTokens): array
    {
        $this->seen[] = ['system' => $system, 'messages' => $messages, 'tools' => $tools];
        $next = array_shift($this->script);

        if ($next instanceof Throwable) {
            throw $next;
        }

        $content = $next === null ? [['type' => 'text', 'text' => 'no tool']] : [['type' => 'tool_use', 'id' => 't', 'name' => 'submit', 'input' => $next]];

        return ['content' => $content, 'stop_reason' => 'tool_use', 'input_tokens' => 50, 'output_tokens' => 10, 'model' => 'fake-model'];
    }
}

function p13Fake(array $script): P13FakeModel
{
    $fake = new P13FakeModel($script);
    app()->instance(CoachModel::class, $fake);
    app()->forgetInstance(AiGateway::class);

    return $fake;
}

/** @return array{0: User, 1: Business, 2: Book, 3: MoneyAccount} */
function p13Ledger(): array
{
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id]);
    Sanctum::actingAs($user);

    return [$user, $business, Book::query()->forBusiness($business)->firstOrFail(), MoneyAccount::query()->forBusiness($business)->firstOrFail()];
}

function p13Url(Business $b, string $path): string
{
    return "/api/v1/businesses/{$b->ulid}/ai/{$path}";
}

function p13Cat(Business $b, string $name, string $kind = 'both'): Category
{
    return Category::create(['business_id' => $b->id, 'name' => $name.' (t)', 'kind' => $kind]);
}

function p13Entry(User $u, Business $b, Book $book, array $extra = []): Entry
{
    return app(EntryService::class)->create($b, $u, $book, $extra + ['type' => 'out', 'amount' => '10.00', 'entry_at' => '2026-03-10 10:00:00']);
}

it('prefers rules, then history, and only asks the model about what is left', function () {
    [$u, $b, $book] = p13Ledger();
    $fuel = p13Cat($b, 'Fuel');
    $rent = p13Cat($b, 'Rent');
    $misc = p13Cat($b, 'Stationery');
    EntryRule::create(['business_id' => $b->id, 'name' => 'Fuel', 'conditions' => [['field' => 'remarks', 'op' => 'contains', 'value' => 'engen']], 'actions' => [['type' => 'set_category', 'value' => $fuel->ulid]], 'apply_on' => ['create']]);
    foreach (range(1, 3) as $i) {
        p13Entry($u, $b, $book, ['remarks' => 'Landlord', 'category_id' => $rent->ulid]);
    }

    $fake = p13Fake([['results' => [['i' => 2, 'category' => 'c'.(Category::query()->forBusiness($b)->orderBy('name')->get()->search(fn ($c) => $c->id === $misc->id) + 1), 'confidence' => 0.8, 'reason' => 'Office items']]]]);
    $res = $this->postJson(p13Url($b, 'suggest-category'), ['items' => [
        ['description' => 'POS ENGEN BORROWDALE', 'type' => 'out'],
        ['description' => 'Landlord', 'type' => 'out'],
        ['description' => 'Pens and paper', 'type' => 'out'],
    ]])->assertOk()->json('data');

    expect($res[0]['source'])->toBe('rules')->and($res[0]['category_id'])->toBe($fuel->ulid)
        ->and($res[1]['source'])->toBe('history')->and($res[1]['category_id'])->toBe($rent->ulid)
        ->and($res[2]['source'])->toBe('ai')->and($res[2]['category_id'])->toBe($misc->ulid)->and($res[2]['confidence'])->toBe(0.8);
    expect($fake->seen)->toHaveCount(1);
    $shown = json_encode($fake->seen[0]['messages']);
    expect($shown)->toContain('Pens and paper')->not->toContain('Landlord')->not->toContain('ENGEN');
    expect(EntrySuggestion::query()->count())->toBe(3);
});

it('caches identical descriptions and never offers a category for the wrong direction', function () {
    [$u, $b] = p13Ledger();
    $sales = p13Cat($b, 'Sales', 'in');
    $other = p13Cat($b, 'Other', 'out');
    $fake = p13Fake([['results' => [['i' => 0, 'category' => 'c'.(Category::query()->forBusiness($b)->orderBy('name')->get()->search(fn ($c) => $c->id === $sales->id) + 1), 'confidence' => 0.9]]]]);

    $r = $this->postJson(p13Url($b, 'suggest-category'), ['items' => [['description' => 'Mystery', 'type' => 'out']]])->assertOk()->json('data');
    expect($r[0]['category_id'])->toBeNull(); // 'Sales' is cash-in only

    $fake->seen = [];
    $fake->script = [['results' => [['i' => 0, 'category' => 'c'.(Category::query()->forBusiness($b)->orderBy('name')->get()->search(fn ($c) => $c->id === $other->id) + 1), 'confidence' => 0.7]]]];
    $first = $this->postJson(p13Url($b, 'suggest-category'), ['items' => [['description' => 'Gadget', 'type' => 'out']]])->json('data');
    $second = $this->postJson(p13Url($b, 'suggest-category'), ['items' => [['description' => 'gadget', 'type' => 'out']]])->json('data');

    expect($first[0]['category_id'])->toBe($other->ulid)->and($second[0]['category_id'])->toBe($other->ulid)->and($fake->seen)->toHaveCount(1);
    expect(AiUsage::query()->where('cached', true)->count())->toBe(1);
});

it('degrades to no suggestion when the model fails, and pauses after repeated failures', function () {
    [$u, $b] = p13Ledger();
    p13Cat($b, 'Misc');
    $fake = p13Fake([new RuntimeException('down'), new RuntimeException('down'), new RuntimeException('down'), ['results' => []]]);

    foreach (['a', 'b', 'c'] as $text) {
        $r = $this->postJson(p13Url($b, 'suggest-category'), ['items' => [['description' => $text, 'type' => 'out']]])->assertOk()->json('data');
        expect($r[0]['category_id'])->toBeNull()->and($r[0]['source'])->toBe('none');
    }

    $this->postJson(p13Url($b, 'suggest-category'), ['items' => [['description' => 'd', 'type' => 'out']]])->assertOk();
    expect($fake->seen)->toHaveCount(3); // the breaker was open for the fourth call
});

it('extracts a receipt into a validated draft and never creates an entry', function () {
    [$u, $b] = p13Ledger();
    $fake = p13Fake([['vendor' => 'Pick n Pay', 'date' => '2026-03-09', 'currency' => 'usd', 'total' => '23.50', 'tax' => '3.07', 'confidence' => 0.92, 'line_items' => [['description' => 'Milk', 'amount' => '2.00'], ['description' => 'bad', 'amount' => 'abc']]]]);
    $before = Entry::query()->count();

    $r = $this->postJson(p13Url($b, 'extract-receipt'), ['file' => UploadedFile::fake()->image('receipt.png')])->assertCreated()->json('data');
    expect($r['status'])->toBe('draft')->and($r['vendor'])->toBe('Pick n Pay')->and($r['currency'])->toBe('USD')->and($r['total'])->toBe('23.50')
        ->and($r['line_items'])->toHaveCount(1)->and($r['suggested_entry']['amount'])->toBe('23.50');
    expect(Entry::query()->count())->toBe($before);
    expect($fake->seen[0]['messages'][0]['content'][0]['type'])->toBe('image');

    $fake->script = [['vendor' => '  ', 'date' => '2026-13-45', 'currency' => 'zzz', 'total' => '-5', 'confidence' => 7]];
    $bad = $this->postJson(p13Url($b, 'extract-receipt'), ['file' => UploadedFile::fake()->image('r2.png')])->assertCreated()->json('data');
    expect($bad['vendor'])->toBeNull()->and($bad['date'])->toBeNull()->and($bad['total'])->toBeNull()->and($bad['currency'])->toBe($b->currency)->and($bad['confidence'])->toEqual(1);

    $this->postJson(p13Url($b, 'extract-receipt'), ['file' => UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')])->assertUnprocessable();
});

it('ranks match candidates for a statement line without confirming anything', function () {
    [$u, $b, $book, $a] = p13Ledger();
    $near = p13Entry($u, $b, $book, ['type' => 'in', 'amount' => '100.00', 'remarks' => 'Invoice 9 Chipo']);
    p13Entry($u, $b, $book, ['type' => 'in', 'amount' => '55.00', 'remarks' => 'Other', 'entry_at' => '2026-03-12 10:00:00']);
    $base = "/api/v1/businesses/{$b->ulid}";
    $s = $this->postJson("$base/statements", ['account_id' => $a->ulid, 'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'opening_balance' => '0', 'closing_balance' => '99.00',
        'lines' => [['date' => '2026-03-11', 'description' => 'TRF CHIPO M', 'amount' => '99.00']]])->assertCreated()->json('data');
    $rec = $this->postJson("$base/reconciliations", ['statement_id' => $s['id']])->assertCreated()->json('data.id');
    $line = $this->getJson("$base/reconciliations/$rec")->json('data.lines.0.id');

    $fake = p13Fake([['ranking' => [['id' => 'e1', 'confidence' => 0.9, 'reason' => 'Same customer'], ['id' => 'zzz', 'confidence' => 1], ['id' => 'e1', 'confidence' => 0.1]]]]);
    $r = $this->postJson(p13Url($b, "reconciliations/$rec/lines/$line/ai-match"))->assertOk()->json('data');

    expect($r['auto_confirm'])->toBeFalse()->and($r['ranking'])->toHaveCount(1)->and($r['ranking'][0]['confidence'])->toBe(0.9);
    expect(json_encode($fake->seen[0]['messages']))->not->toContain($near->ulid);
    expect(EntrySuggestion::query()->where('kind', 'match')->count())->toBe(1);
    $this->getJson("$base/reconciliations/$rec")->assertJsonPath('data.lines.0.status', 'unmatched');
});

it('records feedback and proposes a rule after repeated accepts', function () {
    [$u, $b] = p13Ledger();
    $cat = p13Cat($b, 'Fuel');
    $lastProposal = null;

    foreach (range(1, 3) as $i) {
        $row = EntrySuggestion::create(['business_id' => $b->id, 'kind' => 'category', 'input_hash' => sha1('x'), 'input' => 'ENGEN', 'suggestion' => ['category_id' => $cat->ulid], 'confidence' => 0.8, 'source' => 'ai', 'status' => 'pending']);
        $lastProposal = $this->postJson(p13Url($b, "suggestions/{$row->ulid}/feedback"), ['status' => 'accepted'])->assertOk()->json('data.rule_proposal');
        $i < 3 && expect($lastProposal)->toBeNull();
    }

    expect($lastProposal['conditions'][0]['value'])->toBe('ENGEN')->and($lastProposal['actions'][0]['value'])->toBe($cat->ulid);
    $this->getJson(p13Url($b, 'usage'))->assertJsonPath('data.acceptance.rate', 1);

    $rej = EntrySuggestion::create(['business_id' => $b->id, 'kind' => 'category', 'input_hash' => sha1('y'), 'input' => 'Y', 'suggestion' => [], 'confidence' => 0.1, 'source' => 'ai', 'status' => 'pending']);
    $this->postJson(p13Url($b, "suggestions/{$rej->ulid}/feedback"), ['status' => 'rejected'])->assertOk();
    $this->postJson(p13Url($b, "suggestions/{$rej->ulid}/feedback"), ['status' => 'nope'])->assertUnprocessable();
});

it('keeps suggestions inside the business', function () {
    [$u, $b] = p13Ledger();
    $row = EntrySuggestion::create(['business_id' => $b->id, 'kind' => 'category', 'input_hash' => 'h', 'input' => 'x', 'suggestion' => [], 'confidence' => 0, 'source' => 'ai', 'status' => 'pending']);
    [, $other] = p13Ledger();

    $this->postJson(p13Url($other, "suggestions/{$row->ulid}/feedback"), ['status' => 'accepted'])->assertNotFound();
    $this->postJson(p13Url($b, 'suggest-category'), ['items' => [['description' => 'x', 'type' => 'out']]])->assertNotFound();
});
