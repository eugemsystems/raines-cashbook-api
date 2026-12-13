<?php

use App\Models\BankConnection;
use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Models\InboxItem;
use App\Models\InboxSetting;
use App\Models\MoneyAccount;
use App\Models\StatementLine;
use App\Models\User;
use App\Services\BankFeeds\BankFeedFailed;
use App\Services\BankFeeds\BankFeedProvider;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Coach\CoachModel;
use App\Services\Inbox\InboxService;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
    Cache::flush();
    Storage::fake('local');
    config(['inbox.email_secret' => 'shh', 'inbox.email_domain' => 'in.test', 'services.whatsapp.verify_token' => 'vt', 'services.whatsapp.app_secret' => 'ws', 'services.whatsapp.token' => 'wtok']);
});

class P14Model implements CoachModel
{
    public int $calls = 0;

    /** @param array<string, mixed>|null $reply */
    public function __construct(public ?array $reply) {}

    public function complete(string $system, array $messages, array $tools, int $maxTokens): array
    {
        $this->calls++;
        $content = $this->reply === null ? [['type' => 'text', 'text' => 'no']] : [['type' => 'tool_use', 'id' => 't', 'name' => 'submit', 'input' => $this->reply]];

        return ['content' => $content, 'stop_reason' => 'tool_use', 'input_tokens' => 1, 'output_tokens' => 1, 'model' => 'fake'];
    }
}

function p14Model(?array $reply = null): P14Model
{
    $m = new P14Model($reply ?? ['vendor' => 'Engen', 'date' => '2026-03-09', 'currency' => 'USD', 'total' => '42.00', 'tax' => null, 'confidence' => 0.95, 'line_items' => []]);
    app()->instance(CoachModel::class, $m);

    return $m;
}

/** @return array{0: User, 1: Business, 2: Book, 3: MoneyAccount} */
function p14Ledger(): array
{
    $user = User::factory()->create(['phone' => '+263 77 123 4567']);
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id]);

    return [$user, $business, Book::query()->forBusiness($business)->firstOrFail(), MoneyAccount::query()->forBusiness($business)->firstOrFail()];
}

function p14Url(Business $b, string $path): string
{
    return "/api/v1/businesses/{$b->ulid}/{$path}";
}

function p14Email(array $payload, ?string $secret = 'shh'): TestResponse
{
    $body = json_encode($payload);

    return test()->call('POST', '/api/v1/webhooks/inbound-email', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_INBOUND_SIGNATURE' => hash_hmac('sha256', $body, (string) $secret)], $body);
}

function p14Png(): string
{
    $file = UploadedFile::fake()->image('r.png', 10, 10);

    return base64_encode((string) file_get_contents($file->getRealPath()));
}

it('takes a receipt by email from a team member and queues it for review without touching the ledger', function () {
    [$u, $b] = p14Ledger();
    $model = p14Model();
    Sanctum::actingAs($u);
    $addr = $this->getJson(p14Url($b, 'inbox/settings'))->assertOk()->json('data.email_address');
    expect($addr)->toEndWith('@in.test');
    $before = Entry::query()->count();

    $payload = ['to' => $addr, 'from' => 'Boss <'.$u->email.'>', 'subject' => 'Fuel', 'text' => 'see attached', 'message_id' => 'm1', 'attachments' => [['name' => 'r.png', 'content_type' => 'image/png', 'content' => p14Png()]]];
    p14Email($payload)->assertOk()->assertJsonPath('status', 'received');
    p14Email($payload)->assertOk()->assertJsonPath('status', 'duplicate');

    expect(Entry::query()->count())->toBe($before)->and(InboxItem::query()->count())->toBe(1)->and($model->calls)->toBe(1);
    $item = $this->getJson(p14Url($b, 'inbox'))->assertOk()->assertJsonPath('meta.pending', 1)->json('data.0');
    expect($item['extracted']['total'])->toBe('42.00')->and($item['status'])->toBe('needs_review')->and($item['has_file'])->toBeTrue();
    $this->get(p14Url($b, "inbox/{$item['id']}/file"))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('verifies signatures and ignores unknown addresses and strangers', function () {
    [$u, $b] = p14Ledger();
    p14Model();
    $token = InboxSetting::query()->where('business_id', $b->id)->value('email_token') ?? app(InboxService::class)->settings($b)->email_token;
    $base = ['to' => "$token@in.test", 'from' => $u->email, 'subject' => 's', 'message_id' => 'x'];

    p14Email($base, 'wrong')->assertUnauthorized();
    p14Email(['to' => 'nobody@in.test'] + $base)->assertOk()->assertJsonPath('status', 'ignored');
    p14Email(['from' => 'stranger@evil.test'] + $base)->assertOk()->assertJsonPath('status', 'ignored');
    expect(InboxItem::query()->count())->toBe(0);

    Sanctum::actingAs($u);
    $this->putJson(p14Url($b, 'inbox/settings'), ['allowed_senders' => ['partner@ext.test']])->assertOk();
    p14Email(['from' => 'partner@ext.test', 'message_id' => 'y'] + $base)->assertOk()->assertJsonPath('status', 'received');
});

it('lets a person correct, accept and reject items; accept creates the entry from the inbox', function () {
    [$u, $b, $book, $acct] = p14Ledger();
    p14Model(['vendor' => null, 'date' => null, 'currency' => 'USD', 'total' => null, 'confidence' => 0.2]);
    Sanctum::actingAs($u);
    $res = $this->postJson(p14Url($b, 'inbox/upload'), ['file' => UploadedFile::fake()->image('r.png')])->assertCreated()->json('data');
    expect($res['status'])->toBe('needs_review');

    $this->postJson(p14Url($b, "inbox/{$res['id']}/accept"))->assertUnprocessable(); // no amount yet
    $this->patchJson(p14Url($b, "inbox/{$res['id']}"), ['vendor' => 'Shell', 'date' => '2026-03-08', 'total' => '19.99'])->assertOk();
    $done = $this->postJson(p14Url($b, "inbox/{$res['id']}/accept"), ['book_id' => $book->ulid])->assertOk()->json('data');

    $entry = Entry::query()->where('ulid', $done['entry_id'])->firstOrFail();
    expect($entry->amount_minor)->toBe(1999)->and($entry->source)->toBe('inbox')->and($entry->remarks)->toBe('Shell');
    $this->postJson(p14Url($b, "inbox/{$res['id']}/accept"))->assertUnprocessable()->assertJsonPath('code', 'inbox_closed');

    $two = $this->postJson(p14Url($b, 'inbox/upload'), ['file' => UploadedFile::fake()->image('r2.png')])->json('data.id');
    $this->postJson(p14Url($b, "inbox/$two/reject"))->assertOk()->assertJsonPath('data.status', 'rejected');
});

it('auto-accepts only above the confidence threshold when the business turns it on', function () {
    [$u, $b] = p14Ledger();
    $model = p14Model();
    Sanctum::actingAs($u);
    $this->putJson(p14Url($b, 'inbox/settings'), ['auto_accept' => true, 'auto_accept_confidence' => 0.9])->assertOk();
    $a = $this->postJson(p14Url($b, 'inbox/upload'), ['file' => UploadedFile::fake()->image('a.png')])->assertCreated()->json('data');
    expect($a['status'])->toBe('accepted')->and($a['entry_id'])->not->toBeNull();

    $model->reply['confidence'] = 0.5;
    $b2 = $this->postJson(p14Url($b, 'inbox/upload'), ['file' => UploadedFile::fake()->image('b.png')])->json('data');
    expect($b2['status'])->toBe('needs_review');
});

it('degrades to manual entry when the reader fails', function () {
    [$u, $b] = p14Ledger();
    app()->instance(CoachModel::class, new P14Model(null));
    Sanctum::actingAs($u);
    $r = $this->postJson(p14Url($b, 'inbox/upload'), ['file' => UploadedFile::fake()->image('a.png')])->assertCreated()->json('data');
    expect($r['status'])->toBe('needs_review')->and($r['extracted'])->toBeNull()->and($r['note'])->not->toBeNull();
});

it('handles the WhatsApp handshake and takes images from a verified team member', function () {
    [$u, $b] = p14Ledger();
    p14Model();
    Sanctum::actingAs($u);
    $this->putJson(p14Url($b, 'inbox/settings'), ['whatsapp_enabled' => true])->assertOk();

    $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=vt&hub.challenge=abc')->assertOk()->assertSee('abc');
    $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=bad&hub.challenge=abc')->assertForbidden();

    Http::fake(['graph.test/*' => Http::response(['url' => 'https://graph.test/file/1', 'mime_type' => 'image/png']), 'graph.test/file/1' => Http::response((string) base64_decode(p14Png()))]);
    config(['services.whatsapp.graph_url' => 'https://graph.test/v20']);
    Http::fake(['graph.test/v20/media1' => Http::response(['url' => 'https://graph.test/file/1', 'mime_type' => 'image/png']), 'graph.test/file/1' => Http::response((string) base64_decode(p14Png()))]);

    $msg = fn (string $from) => ['entry' => [['changes' => [['value' => ['messages' => [['from' => $from, 'id' => 'wamid.1', 'type' => 'image', 'image' => ['id' => 'media1', 'mime_type' => 'image/png', 'caption' => 'lunch']]]]]]]]];
    $send = function (array $p, string $secret = 'ws') {
        $body = json_encode($p);

        return test()->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret)], $body);
    };

    $send($msg('263771234567'), 'bad')->assertUnauthorized();
    $send($msg('263700000000'))->assertOk(); // unknown number
    expect(InboxItem::query()->count())->toBe(0);
    $send($msg('263771234567'))->assertOk();
    $send($msg('263771234567'))->assertOk(); // retry
    expect(InboxItem::query()->count())->toBe(1)->and(InboxItem::query()->first()->channel)->toBe('whatsapp');
});

it('keeps the inbox inside the business and behind the permission', function () {
    [$u, $b] = p14Ledger();
    [$other] = p14Ledger();
    $item = InboxItem::create(['business_id' => $b->id, 'channel' => 'upload', 'status' => 'needs_review']);
    Sanctum::actingAs($other);
    $this->getJson(p14Url($b, 'inbox'))->assertNotFound();
    $this->getJson(p14Url($b, "inbox/{$item->ulid}"))->assertNotFound();
});

class P14Feed implements BankFeedProvider
{
    public static bool $fail = false;

    public function fetch(BankConnection $connection, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if (self::$fail) {
            throw new BankFeedFailed('consent expired', true);
        }

        return ['opening_balance' => '0', 'closing_balance' => '75.00', 'lines' => [
            ['date' => $to->subDay()->toDateString(), 'description' => 'SALARY', 'amount' => '100.00'],
            ['date' => $to->toDateString(), 'description' => 'FEE', 'amount' => '-25.00'],
        ]];
    }
}

it('syncs a bank feed into statement lines, never entries, without duplicates', function () {
    config(['bank_feeds.providers' => ['testbank' => P14Feed::class]]);
    P14Feed::$fail = false;
    [$u, $b, , $acct] = p14Ledger();
    Sanctum::actingAs($u);
    $this->postJson(p14Url($b, 'bank-connections'), ['account_id' => $acct->ulid, 'provider' => 'nobank', 'consent_ref' => 'x'])->assertUnprocessable();
    $c = $this->postJson(p14Url($b, 'bank-connections'), ['account_id' => $acct->ulid, 'provider' => 'testbank', 'consent_ref' => 'secret-consent'])->assertCreated()->json('data');
    expect(json_encode($c))->not->toContain('secret-consent');
    expect(BankConnection::query()->first()->getRawOriginal('consent_ref'))->not->toBe('secret-consent');
    $before = Entry::query()->count();

    $this->postJson(p14Url($b, "bank-connections/{$c['id']}/sync"))->assertOk()->assertJsonPath('data.result.imported', 2);
    $this->postJson(p14Url($b, "bank-connections/{$c['id']}/sync"))->assertOk()->assertJsonPath('data.result.duplicates', 2);
    expect(StatementLine::query()->count())->toBe(2)->and(Entry::query()->count())->toBe($before);

    P14Feed::$fail = true;
    $this->postJson(p14Url($b, "bank-connections/{$c['id']}/sync"))->assertOk()->assertJsonPath('data.status', 'expired');
    $this->artisan('bank-feeds:sync')->assertSuccessful();
    $this->deleteJson(p14Url($b, "bank-connections/{$c['id']}"))->assertNoContent();
});
