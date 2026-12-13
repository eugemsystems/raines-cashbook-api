<?php

use App\Models\Book;
use App\Models\Business;
use App\Models\BusinessFxOverride;
use App\Models\Entry;
use App\Models\FxRate;
use App\Models\InsightAlert;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Notifications\BusinessNoticeNotification;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\EntryService;
use App\Services\Cashbooks\MoneyAccountService;
use Database\Seeders\BusinessTaxonomySeeder;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
});

/** @return array{0: User, 1: Business, 2: Book, 3: MoneyAccount} */
function p12Ledger(): array
{
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id]);

    return [$user, $business, Book::query()->forBusiness($business)->firstOrFail(), MoneyAccount::query()->forBusiness($business)->firstOrFail()];
}

function p12Url(Business $b, string $path): string
{
    return "/api/v1/businesses/{$b->ulid}/{$path}";
}

function p12Entry(User $u, Business $b, Book $book, string $type, string $amount, array $extra = []): Entry
{
    return app(EntryService::class)->create($b, $u, $book, $extra + ['type' => $type, 'amount' => $amount, 'entry_at' => now()->toDateString().' 10:00:00']);
}

it('flags three round-number payments within a month', function () {
    [$u, $b, $book] = p12Ledger();
    p12Entry($u, $b, $book, 'in', '50000');
    p12Entry($u, $b, $book, 'out', '1000.00');
    p12Entry($u, $b, $book, 'out', '2000.00');
    expect(InsightAlert::query()->where('type', 'round_numbers')->count())->toBe(0);

    p12Entry($u, $b, $book, 'out', '3000.00');
    $alert = InsightAlert::query()->where('type', 'round_numbers')->first();
    expect($alert)->not->toBeNull()->and($alert->severity)->toBe('info');

    p12Entry($u, $b, $book, 'out', '4000.00'); // same account and month: no second alert
    expect(InsightAlert::query()->where('type', 'round_numbers')->count())->toBe(1);
});

it('raises an alert when the entry is saved and emails owners and admins about warnings', function () {
    Notification::fake();
    [$u, $b, $book] = p12Ledger();
    p12Entry($u, $b, $book, 'in', '1000');
    p12Entry($u, $b, $book, 'out', '37.50', ['remarks' => 'Printer paper']);
    p12Entry($u, $b, $book, 'out', '37.50', ['remarks' => 'Printer paper']);

    expect(InsightAlert::query()->where('type', 'duplicate_entry')->where('status', 'open')->count())->toBe(1);
    Notification::assertSentTo($u, BusinessNoticeNotification::class);
});

it('does not run entry-time checks for imports and never blocks saving', function () {
    [$u, $b, $book] = p12Ledger();
    p12Entry($u, $b, $book, 'in', '1000');
    $svc = app(EntryService::class);
    $svc->create($b, $u, $book, ['type' => 'out', 'amount' => '37.50', 'remarks' => 'Same', 'entry_at' => now()->toDateString().' 10:00:00'], null, 'import');
    $svc->create($b, $u, $book, ['type' => 'out', 'amount' => '37.50', 'remarks' => 'Same', 'entry_at' => now()->toDateString().' 10:00:00'], null, 'import');

    expect(InsightAlert::query()->count())->toBe(0);
});

it('converts entries at the business\'s own rate instead of the platform rate', function () {
    [$u, $b, $book] = p12Ledger();
    $zar = app(MoneyAccountService::class)->create($b, ['name' => 'Rand', 'kind' => 'bank', 'currency' => 'ZAR', 'opening_balance' => '0']);
    $book->forceFill(['currency' => 'ZAR'])->save(); // a rand cashbook: its entries use rand accounts
    FxRate::create(['rate_date' => today(), 'base' => 'USD', 'quote' => 'ZAR', 'rate' => '18', 'source' => 'provider']);
    Sanctum::actingAs($u);

    $this->putJson(p12Url($b, 'fx-overrides'), ['base' => 'zar', 'quote' => 'usd', 'rate' => '0.05'])->assertOk()->assertJsonPath('data.base', 'ZAR');
    $e = p12Entry($u, $b, $book, 'in', '1800', ['account_id' => $zar->ulid]);
    expect($e->base_amount_minor)->toBe(9000); // 1800 ZAR x 0.05 (own rate), not 100.00 at the platform's 18

    $inverse = $this->putJson(p12Url($b, 'fx-overrides'), ['base' => 'USD', 'quote' => 'ZAR', 'rate' => '20'])->assertOk()->json('data');
    $this->getJson(p12Url($b, 'fx-overrides'))->assertOk()->assertJsonCount(2, 'data');
    $this->deleteJson(p12Url($b, 'fx-overrides/'.$inverse['id']))->assertNoContent();
    BusinessFxOverride::query()->delete();
    expect(p12Entry($u, $b, $book, 'in', '1800', ['account_id' => $zar->ulid])->base_amount_minor)->toBe(10000);

    $this->putJson(p12Url($b, 'fx-overrides'), ['base' => 'USD', 'quote' => 'USD', 'rate' => 1])->assertUnprocessable();
});

it('reports unrealised exchange gain and loss on foreign accounts', function () {
    [$u, $b, $book] = p12Ledger();
    $zar = app(MoneyAccountService::class)->create($b, ['name' => 'Rand', 'kind' => 'bank', 'currency' => 'ZAR', 'opening_balance' => '0']);
    $book->forceFill(['currency' => 'ZAR'])->save(); // a rand cashbook: its entries use rand accounts
    FxRate::create(['rate_date' => today()->subDays(2), 'base' => 'USD', 'quote' => 'ZAR', 'rate' => '18', 'source' => 'provider']);
    p12Entry($u, $b, $book, 'in', '1800', ['account_id' => $zar->ulid]); // booked at 100.00 USD
    FxRate::create(['rate_date' => today(), 'base' => 'USD', 'quote' => 'ZAR', 'rate' => '20', 'source' => 'provider']); // rand weakened: 1800 ZAR is now 90.00 USD
    Sanctum::actingAs($u);

    $r = $this->getJson(p12Url($b, 'insights/fx/unrealised'))->assertOk()->json('data');
    expect($r['accounts'])->toHaveCount(1)->and($r['accounts'][0]['unrealised']['minor'])->toBe(-1000)->and($r['total']['minor'])->toBe(-1000)->and($r['base_currency'])->toBe('USD');
});

it('builds a consolidated forecast in the base currency', function () {
    [$u, $b, $book, $usd] = p12Ledger();
    $zar = app(MoneyAccountService::class)->create($b, ['name' => 'Rand', 'kind' => 'bank', 'currency' => 'ZAR', 'opening_balance_minor' => 200000]);
    FxRate::create(['rate_date' => today(), 'base' => 'USD', 'quote' => 'ZAR', 'rate' => '20', 'source' => 'provider']);
    p12Entry($u, $b, $book, 'in', '500', ['account_id' => $usd->ulid]);
    Sanctum::actingAs($u);

    $r = $this->getJson(p12Url($b, 'insights/forecast/consolidated?days=30'))->assertOk()->json('data');
    expect($r['currency'])->toBe('USD')->and($r['opening']['minor'])->toBe(60000)->and($r['series'])->toHaveCount(30)->and($r['skipped_accounts'])->toBe([]);

    BusinessFxOverride::create(['business_id' => $b->id, 'base' => 'ZAR', 'quote' => 'USD', 'rate' => '0.1']);
    $again = $this->getJson(p12Url($b, 'insights/forecast/consolidated?days=30'))->assertOk()->json('data');
    expect($again['opening']['minor'])->toBe(70000); // 500 + 2000 ZAR x 0.1
});

it('keeps FX insights private to members with the right permission', function () {
    [$u, $b] = p12Ledger();
    [$other] = p12Ledger();
    Sanctum::actingAs($other);
    $this->getJson(p12Url($b, 'insights/fx/unrealised'))->assertNotFound();
    $this->putJson(p12Url($b, 'fx-overrides'), ['base' => 'USD', 'quote' => 'ZAR', 'rate' => 1])->assertNotFound();
});
