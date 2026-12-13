<?php

use App\Models\Book;
use App\Models\Entry;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Paste\PastedTextParser;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function daySheet(): string
{
    return <<<'TXT'
4102                                       $23
4105                                       $1648
4106                                       $882
4076                                       $40
4096                                      $61
4095                                      $2570
4093.                                     $301
4073.                                     $3000
3191.                                      $433
4075.                                     $202
4072.                                     $100
4070.                                     $88
4068.                                    $190
4067.                                    $362
4059.                                   $120



Total  Cash                 $10020
Balance    25  Nov .   $2476
*Grand Total              $12496


EXPENSES
Delivery guys lunch.              $2
Collected by Kudzi.               $6600
Collected by Kudzi.               $2500
Lunch.                                     $81
Logistics airtime                    $2
License top up.                      $30
Protech purchase .                $1100
Parking.    .                              $1
Collected by Kudzi.                $2100



                                                       Total  Expenses                 $12416
TXT;
}

function pasteSetup(): array
{
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Paste '.$user->id]);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    Sanctum::actingAs($user);

    return [$business, "/api/v1/businesses/{$business->ulid}", $book];
}

it('reads the example day sheet and matches every written total', function () {
    $parser = new PastedTextParser;
    $read = $parser->parse(daySheet());
    $checks = $parser->check($read['rows'], $read['totals']);

    expect($read['rows'])->toHaveCount(25)->and($read['warnings'])->toBe([])
        ->and(array_column($checks, 'ok'))->toBe([true, true, true])
        ->and($read['rows'][0])->toMatchArray(['type' => 'in', 'amount' => '23', 'remarks' => 'Ref 4102', 'category' => 'Sales'])
        ->and($read['rows'][15])->toMatchArray(['type' => 'in', 'amount' => '2476', 'brought_forward' => true])
        ->and($read['rows'][17])->toMatchArray(['type' => 'out', 'category' => PastedTextParser::COLLECTION])
        ->and($read['rows'][22])->toMatchArray(['remarks' => 'Protech purchase', 'category' => 'Purchases']);
});

it('previews, saves, flags repeats and reports profit apart from collections', function () {
    [$business, $api, $book] = pasteSetup();
    $url = "{$api}/books/{$book->ulid}/pasted-records";

    $preview = $this->postJson("{$url}/preview", ['text' => daySheet(), 'date' => '2026-11-26'])->assertOk()->json('data');
    expect(Entry::query()->forBusiness($business)->count())->toBe(0);

    $this->postJson($url, ['date' => '2026-11-26', 'rows' => $preview['rows']], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->assertJsonPath('data.created', 25);

    $again = $this->postJson("{$url}/preview", ['text' => daySheet(), 'date' => '2026-11-26'])->json('data.rows');
    expect(array_sum(array_column($again, 'duplicate')))->toBe(25);

    $report = $this->getJson("{$api}/reports/detailed?book_id={$book->ulid}&duration=all_time")->assertOk()->json('data');
    expect($report['totals'])->toMatchArray(['revenue' => '10020.00', 'brought_forward' => '2476.00', 'expenses' => '1216.00', 'collections' => '11200.00', 'profit' => '8804.00', 'net_cash' => '80.00'])
        ->and($report['months'][0]['month'])->toBe('2026-11')
        ->and($report['months'][0]['days'][0]['date'])->toBe('2026-11-26')
        ->and($report['totals']['spending'][0])->toMatchArray(['name' => 'Purchases', 'amount' => '1100.00']);
});

it('drops amounts an AI made up and falls back when the AI fails', function () {
    [, $api, $book] = pasteSetup();
    $url = "{$api}/books/{$book->ulid}/pasted-records/preview";
    config(['services.gemini.api_key' => 'test-key']);

    $reply = fn (array $rows) => ['candidates' => [['content' => ['parts' => [['text' => json_encode(['rows' => $rows])]]]]]];
    Http::fakeSequence()
        ->push($reply([['type' => 'out', 'amount' => '5', 'remarks' => 'Bread', 'category' => 'Meals'], ['type' => 'out', 'amount' => '999', 'remarks' => 'Invented', 'category' => 'Meals']]))
        ->push('', 429);

    $first = $this->postJson($url, ['text' => 'paid five for bread $5', 'date' => '2026-11-26', 'use_ai' => true])->assertOk()->json('data');
    expect($first['reader'])->toBe('ai')->and($first['rows'])->toHaveCount(1);

    $second = $this->postJson($url, ['text' => 'Bread  $5', 'date' => '2026-11-26', 'use_ai' => true])->assertOk()->json('data');
    expect($second['reader'])->toBe('rules')->and($second['rows'])->toHaveCount(1)->and($second['notice'])->toContain('reached their limit');
});

it('saves many typed lines at once with shared fields, all or none', function () {
    [$business, $api, $book] = pasteSetup();
    $url = "{$api}/books/{$book->ulid}/entries/batch";
    $send = fn (array $body) => $this->postJson($url, $body, ['Idempotency-Key' => (string) Str::uuid()]);
    $category = $this->postJson("{$api}/categories", ['name' => 'Room sales', 'kind' => 'both'])->assertCreated()->json('data.id');

    $body = ['type' => 'in', 'entry_at' => '2026-11-26T09:00:00Z', 'category_id' => $category, 'contact' => ['name' => 'Walk in'],
        'rows' => [['amount' => '23', 'remarks' => '4102'], ['amount' => '45.50', 'remarks' => '4103'], ['amount' => '81']]];
    $send($body)->assertCreated()->assertJsonPath('data.created', 3);

    $entries = Entry::query()->forBusiness($business)->orderBy('entry_at')->get();
    expect($entries->pluck('remarks')->all())->toBe(['4102', '4103', null])
        ->and($entries->sum('amount_minor'))->toBe(14950)
        ->and($entries->pluck('category_id')->unique())->toHaveCount(1)
        ->and($entries->pluck('contact_id')->unique()->filter())->toHaveCount(1);

    $send(['type' => 'in', 'rows' => [['amount' => '10'], ['amount' => '0']]])->assertUnprocessable();
    $send(['type' => 'in', 'rows' => [['amount' => 'ten']]])->assertUnprocessable()->assertJsonValidationErrors('rows.0.amount');
    $send(['type' => 'in', 'rows' => array_fill(0, 101, ['amount' => '1'])])->assertUnprocessable();
    expect(Entry::query()->forBusiness($business)->count())->toBe(3);

    // A time without an offset is on the business's clock, for one entry and for many.
    $business->update(['timezone' => 'Africa/Harare']);
    $send(['type' => 'in', 'entry_at' => '2026-12-01T23:20:00', 'rows' => [['amount' => '7', 'remarks' => 'late']]])->assertCreated();
    $this->postJson("{$api}/books/{$book->ulid}/entries", ['type' => 'in', 'amount' => '8', 'remarks' => 'late one', 'entry_at' => '2026-12-01T23:20:00'], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    expect(Entry::query()->forBusiness($business)->where('remarks', 'like', 'late%')->get()->map(fn (Entry $e) => $e->entry_at->utc()->format('Y-m-d H:i'))->all())
        ->toBe(['2026-12-01 21:20', '2026-12-01 21:20']);
});
