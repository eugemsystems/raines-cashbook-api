<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Health\FxRatesCheck;
use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Category;
use App\Models\Entry;
use App\Models\ForecastSnapshot;
use App\Models\FxRate;
use App\Models\InsightAlert;
use App\Models\MoneyAccount;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\EntryService;
use App\Services\Cashbooks\MoneyAccountService;
use App\Services\Fx\FxRateUnavailable;
use App\Services\Fx\FxRefresher;
use App\Services\FxService;
use App\Services\Insights\AnomalyService;
use App\Services\Insights\ForecastService;
use App\Services\Recurring\RecurringService;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTaxonomySeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
});

/** @return array{0: User, 1: Business, 2: Book, 3: MoneyAccount} */
function p10Ledger(): array
{
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id]);

    return [$user, $business, Book::query()->forBusiness($business)->firstOrFail(), MoneyAccount::query()->forBusiness($business)->firstOrFail()];
}

function p10Entry(User $u, Business $b, Book $book, string $type, string $amount, string $date, array $extra = []): Entry
{
    return app(EntryService::class)->create($b, $u, $book, $extra + ['type' => $type, 'amount' => $amount, 'entry_at' => $date.' 10:00:00']);
}

function p10Url(Business $b, string $path): string
{
    return "/api/v1/businesses/{$b->ulid}/{$path}";
}

// ---- exchange rates

it('refreshes provider rates for the currencies in use and ignores everything else', function () {
    [$u, $b] = p10Ledger();
    app(MoneyAccountService::class)->create($b, ['name' => 'Rand', 'kind' => 'bank', 'currency' => 'ZAR', 'opening_balance' => '0']);
    config(['fx.provider.url' => 'https://fx.test/latest?base={base}', 'fx.base' => 'USD']);
    Http::fake(['fx.test/*' => Http::response(['rates' => ['ZAR' => 18.25, 'EUR' => 0.9, 'XXX' => 'nope']])]);

    expect(app(FxRefresher::class)->refresh())->toBe(1);
    $row = FxRate::query()->firstOrFail();
    expect([$row->base, $row->quote, $row->source, (float) $row->rate])->toBe(['USD', 'ZAR', 'provider', 18.25]);

    expect(app(FxRefresher::class)->refresh())->toBe(1)->and(FxRate::query()->count())->toBe(1); // same day: updated, not duplicated
    expect((new FxRatesCheck)->run()->status->value)->toBe('ok');
});

it('records a failed refresh and flags it in health', function () {
    p10Ledger();
    app(MoneyAccountService::class)->create(Business::query()->firstOrFail(), ['name' => 'Rand', 'kind' => 'bank', 'currency' => 'ZAR', 'opening_balance' => '0']);
    config(['fx.provider.url' => 'https://fx.test/latest?base={base}']);
    Http::fake(['fx.test/*' => Http::response('boom', 500)]);

    $this->artisan('fx:refresh')->assertFailed();
    expect((new FxRatesCheck)->run()->status->value)->toBe('failed');

    config(['fx.provider.url' => '']);
    $this->artisan('fx:refresh')->assertSuccessful();
    expect((new FxRatesCheck)->run()->status->value)->toBe('ok');
});

it('resolves direct, inverse and crossed rates, prefers admin overrides and refuses stale provider rates', function () {
    $svc = app(FxService::class);
    $today = today();
    FxRate::create(['rate_date' => $today, 'base' => 'USD', 'quote' => 'ZAR', 'rate' => '18', 'source' => 'provider']);
    FxRate::create(['rate_date' => $today, 'base' => 'USD', 'quote' => 'EUR', 'rate' => '0.9', 'source' => 'provider']);

    expect($svc->rate('USD', 'ZAR'))->toBe('18.0000000000')->and(bccomp($svc->rate('ZAR', 'USD'), '0.0555555555', 10))->toBe(0)
        ->and(bccomp($svc->rate('ZAR', 'EUR'), bcmul(bcdiv('1', '18', 10), '0.9', 10), 10))->toBe(0);

    FxRate::create(['rate_date' => $today, 'base' => 'USD', 'quote' => 'ZAR', 'rate' => '19', 'source' => 'admin']);
    expect($svc->rate('USD', 'ZAR'))->toBe('19.0000000000');

    FxRate::query()->where('source', 'admin')->delete();
    FxRate::query()->update(['rate_date' => today()->subDays(30)]);
    expect(fn () => $svc->rate('USD', 'ZAR'))->toThrow(FxRateUnavailable::class);
});

it('lets entries in a foreign-currency account use a published rate', function () {
    [$u, $b, $book] = p10Ledger();
    $zar = app(MoneyAccountService::class)->create($b, ['name' => 'Rand', 'kind' => 'bank', 'currency' => 'ZAR', 'opening_balance' => '0']);
    $book->forceFill(['currency' => 'ZAR'])->save();
    $data = ['type' => 'in', 'amount' => '1800', 'entry_at' => today()->toDateString().' 10:00:00', 'account_id' => $zar->ulid];

    // No published rate yet: the entry still saves in rand, without a main-currency value.
    $first = app(EntryService::class)->create($b, $u, $book, $data);
    expect($first->amount_minor)->toBe(180000)->and($first->base_amount_minor)->toBe(0)->and($first->fx_rate)->toBeNull();

    FxRate::create(['rate_date' => today(), 'base' => 'USD', 'quote' => 'ZAR', 'rate' => '18', 'source' => 'provider']);
    $entry = app(EntryService::class)->create($b, $u, $book, $data);

    expect($entry->base_amount_minor)->toBe(10000);
});

it('serves the rate lookup to members and the override API to staff with the permission', function () {
    [$u, $b] = p10Ledger();
    $admin = User::factory()->create();
    $this->seed(RoleSeeder::class);
    $admin->assignRole('super-admin');
    FxRate::create(['rate_date' => today(), 'base' => 'USD', 'quote' => 'ZAR', 'rate' => '18', 'source' => 'provider']);
    Sanctum::actingAs($u);

    $this->getJson(p10Url($b, 'fx-rates?from=usd&to=zar'))->assertOk()->assertJsonPath('data.source', 'provider');
    $this->getJson(p10Url($b, 'fx-rates?from=ZAR&to=USD'))->assertOk()->assertJsonPath('data.source', 'provider');
    $this->getJson(p10Url($b, 'fx-rates?from=USD&to=USD'))->assertOk()->assertJsonPath('data.rate', '1');
    $this->getJson(p10Url($b, 'fx-rates?from=USD&to=EUR'))->assertNotFound()->assertJsonPath('code', 'fx_rate_unavailable');

    $this->putJson('/api/v1/admin/fx-rates', ['base' => 'USD', 'quote' => 'ZAR', 'rate' => 19])->assertForbidden();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->unix()])->withHeader('Referer', 'http://localhost');
    $id = $this->putJson('/api/v1/admin/fx-rates', ['base' => 'USD', 'quote' => 'ZAR', 'rate' => 19])->assertCreated()->assertJsonPath('data.source', 'admin')->json('data.id');
    expect(app(FxService::class)->rate('USD', 'ZAR'))->toBe('19.0000000000');
    $this->deleteJson("/api/v1/admin/fx-rates/{$id}")->assertOk();
    expect(AuditLog::query()->where('event', 'admin.fx.override')->exists())->toBeTrue();
});

// ---- forecast

it('forecasts from the balance, recurring items and unscheduled history, with a history guard', function () {
    [$u, $b, $book, $a] = p10Ledger();
    $svc = app(ForecastService::class);

    p10Entry($u, $b, $book, 'in', '1000', today()->subDays(3)->toDateString());
    $short = $svc->forecast($b, $a, 30);
    expect($short['assumptions']['history'])->toBe('insufficient')->and($short['opening']['minor'])->toBe(100000)
        ->and(end($short['series'])['projected']['minor'])->toBe(100000); // nothing scheduled, no trusted history: flat

    // history: +50 in / -20 out on alternating days for 70 days  => unscheduled mean is positive
    for ($i = 70; $i >= 1; $i--) {
        $date = today()->subDays($i)->toDateString();
        p10Entry($u, $b, $book, $i % 2 === 0 ? 'in' : 'out', $i % 2 === 0 ? '50' : '20', $date);
    }

    $f = $svc->forecast($b, $a, 60);
    expect($f['assumptions']['history'])->toBe('sufficient')->and($f['series'])->toHaveCount(60)->and($f['checkpoints'])->toHaveCount(2)
        ->and($f['series'][59]['projected']['minor'])->toBeGreaterThan($f['opening']['minor'])
        ->and($f['series'][59]['low']['minor'])->toBeLessThan($f['series'][59]['projected']['minor'])
        ->and($f['negative_on'])->toBeNull()->and($f['runway_days'])->toBeNull();

    $again = $svc->forecast($b, $a, 60);
    expect($again['series'])->toBe($f['series']); // deterministic
});

it('adds scheduled recurring items and warns when the balance will go negative', function () {
    [$u, $b, $book, $a] = p10Ledger();
    p10Entry($u, $b, $book, 'in', '300', today()->subDays(2)->toDateString());
    app(RecurringService::class)->create($b, $u, $book, [
        'name' => 'Rent', 'kind' => 'entry', 'template' => ['type' => 'out', 'amount' => '200'], 'frequency' => 'monthly', 'interval' => 1,
        'starts_on' => today()->addDays(5)->toDateString(), 'auto_post' => true, 'catch_up' => 'skip',
    ]);

    $f = app(ForecastService::class)->forecast($b, $a, 90);

    expect($f['scheduled'])->toHaveCount(3)->and($f['scheduled'][0]['amount']['minor'])->toBe(-20000)
        ->and($f['negative_on'])->toBe(today()->addDays(5)->addMonthNoOverflow()->toDateString())
        ->and($f['runway_days'])->toBeInt()->and($f['lowest']['minor'])->toBeLessThan(0);
});

it('skips sweep rules in the forecast and says so', function () {
    [$u, $b, $book, $a] = p10Ledger();
    $bank = app(MoneyAccountService::class)->create($b, ['name' => 'Bank', 'kind' => 'bank', 'currency' => $a->currency, 'opening_balance' => '0']);
    app(RecurringService::class)->create($b, $u, $book, [
        'name' => 'Sweep', 'kind' => 'transfer', 'template' => ['from_account_id' => $a->ulid, 'to_account_id' => $bank->ulid, 'sweep_above' => '100'],
        'frequency' => 'weekly', 'interval' => 1, 'starts_on' => today()->addDay()->toDateString(), 'auto_post' => true, 'catch_up' => 'skip',
    ]);

    expect(app(ForecastService::class)->forecast($b, $a, 30)['assumptions']['skipped_rules'])->toBe(['Sweep']);
});

it('sweeps the surplus above a threshold and does nothing below it', function () {
    [$u, $b, $book, $a] = p10Ledger();
    $bank = app(MoneyAccountService::class)->create($b, ['name' => 'Bank', 'kind' => 'bank', 'currency' => $a->currency, 'opening_balance' => '0']);
    p10Entry($u, $b, $book, 'in', '350', today()->subDay()->toDateString());
    $rule = app(RecurringService::class)->create($b, $u, $book, [
        'name' => 'Sweep', 'kind' => 'transfer', 'template' => ['from_account_id' => $a->ulid, 'to_account_id' => $bank->ulid, 'sweep_above' => '100'],
        'frequency' => 'daily', 'interval' => 1, 'starts_on' => today()->toDateString(), 'auto_post' => true, 'catch_up' => 'post_all',
    ]);

    app(RecurringService::class)->run($rule, $b, CarbonImmutable::parse(today()->toDateString()));
    $svc = app(MoneyAccountService::class);
    expect($svc->balance($a->fresh())['balance_minor'])->toBe(10000)->and($svc->balance($bank->fresh())['balance_minor'])->toBe(25000);

    app(RecurringService::class)->run($rule->fresh(), $b, CarbonImmutable::parse(today()->addDay()->toDateString()));
    expect(RecurringOccurrence::query()->where('rule_id', $rule->id)->where('status', 'skipped')->count())->toBe(1)->and($svc->balance($a->fresh())['balance_minor'])->toBe(10000);
});

it('stores snapshots, settles them against reality and reports accuracy', function () {
    [$u, $b, $book, $a] = p10Ledger();
    p10Entry($u, $b, $book, 'in', '500', today()->subDays(20)->toDateString());
    $svc = app(ForecastService::class);

    expect($svc->snapshot($b))->toBe(3)->and($svc->snapshot($b))->toBe(3)->and(ForecastSnapshot::query()->count())->toBe(3);

    // pretend the projections were made 40 days ago, so their targets have passed
    ForecastSnapshot::query()->delete();

    foreach ([10, 20, 30] as $h) {
        ForecastSnapshot::create(['business_id' => $b->id, 'money_account_id' => $a->id, 'made_on' => today()->subDays(40), 'target_date' => today()->subDays(40 - $h), 'projected_minor' => 40000 + $h * 100, 'low_minor' => 30000, 'high_minor' => 60000]);
    }

    expect($svc->settle($b))->toBe(3);
    $acc = $svc->accuracy($b, $a);
    expect($acc['samples'])->toBe(3)->and($acc['mean_abs_error_pct'])->not->toBeNull()->and($acc['by_horizon'])->toHaveCount(3);
});

it('serves the forecast API with permissions', function () {
    [$u, $b, , $a] = p10Ledger();
    Sanctum::actingAs($u);
    $this->getJson(p10Url($b, 'insights/forecast?days=30'))->assertOk()->assertJsonPath('data.account_id', $a->ulid)->assertJsonCount(30, 'data.series');
    $this->getJson(p10Url($b, 'insights/forecast?days=3'))->assertUnprocessable();
    $this->getJson(p10Url($b, 'insights/forecast/accuracy'))->assertOk()->assertJsonPath('data.samples', 0);

    $employee = User::factory()->create();
    BusinessMember::create(['business_id' => $b->id, 'user_id' => $employee->id, 'role' => BusinessRole::from(BusinessRole::EMPLOYEE), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    Sanctum::actingAs($employee);
    $this->getJson(p10Url($b, 'insights/forecast'))->assertForbidden();

    [$other] = p10Ledger();
    Sanctum::actingAs($other);
    $this->getJson(p10Url($b, 'insights/forecast'))->assertNotFound();
});

// ---- anomalies

it('flags duplicates, unusual spend and large cash-outs once, and keeps dismissed alerts dismissed', function () {
    [$u, $b, $book] = p10Ledger();
    p10Entry($u, $b, $book, 'in', '5000', today()->subDays(40)->toDateString());

    for ($i = 1; $i <= 10; $i++) {
        p10Entry($u, $b, $book, 'out', (string) (40 + $i), today()->subDays(40 - $i)->toDateString(), ['remarks' => 'Fuel '.$i]);
    }

    $svc = app(AnomalyService::class);
    $svc->scan($b); // history only: nothing unusual yet
    InsightAlert::query()->delete();

    p10Entry($u, $b, $book, 'out', '75', today()->toDateString(), ['remarks' => 'Supplier lunch']);
    p10Entry($u, $b, $book, 'out', '75', today()->toDateString(), ['remarks' => 'Supplier lunch']);
    p10Entry($u, $b, $book, 'out', '2500', today()->toDateString(), ['remarks' => 'Generator']);

    expect($svc->scan($b))->toBe(0); // the entry-time checks (phase 12) already raised them when the entries were saved
    $new = InsightAlert::query()->count();
    $types = InsightAlert::query()->pluck('type')->sort()->values()->all();

    expect($new)->toBe(count($types))->and($types)->toContain('duplicate_entry')->toContain('large_cash_out')
        ->and($svc->scan($b))->toBe(0); // same findings never alert twice

    Sanctum::actingAs($u);
    $alert = InsightAlert::query()->where('type', 'duplicate_entry')->firstOrFail();
    $this->getJson(p10Url($b, 'insights/alerts'))->assertOk()->assertJsonPath('meta.open', $new);
    $this->patchJson(p10Url($b, "insights/alerts/{$alert->ulid}"), ['status' => 'dismissed'])->assertOk()->assertJsonPath('data.status', 'dismissed');
    expect($svc->scan($b))->toBe(0)->and($alert->fresh()->status)->toBe('dismissed');
    $this->getJson(p10Url($b, 'insights/alerts?status=dismissed'))->assertOk()->assertJsonCount(1, 'data');
});

it('flags an expense far above its category history', function () {
    [$u, $b, $book] = p10Ledger();
    $cat = Category::create(['business_id' => $b->id, 'name' => 'Fuel', 'type' => 'expense', 'sort' => 1]);
    p10Entry($u, $b, $book, 'in', '99999', today()->subDays(60)->toDateString());

    for ($i = 1; $i <= 10; $i++) {
        p10Entry($u, $b, $book, 'out', (string) (50 + $i), today()->subDays(50 - $i)->toDateString(), ['category_id' => $cat->ulid]);
    }

    InsightAlert::query()->delete();
    p10Entry($u, $b, $book, 'out', '900', today()->toDateString(), ['category_id' => $cat->ulid]);
    app(AnomalyService::class)->scan($b);

    expect(InsightAlert::query()->where('type', 'unusual_spend')->count())->toBe(1);
});

it('flags after-hours bulk entries by an employee', function () {
    [$u, $b, $book] = p10Ledger();
    $employee = User::factory()->create();
    BusinessMember::create(['business_id' => $b->id, 'user_id' => $employee->id, 'role' => BusinessRole::from(BusinessRole::EMPLOYEE), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    BookMember::create(['book_id' => $book->id, 'user_id' => $employee->id, 'role' => 'data_operator', 'can_view_totals' => false]);

    for ($i = 0; $i < 6; $i++) {
        $e = p10Entry($employee, $b, $book, 'in', (string) (10 + $i), today()->toDateString());
        Entry::query()->whereKey($e->id)->update(['created_at' => CarbonImmutable::now($b->timezone)->setTime(23, 30)->utc()]);
    }

    app(AnomalyService::class)->scan($b, CarbonImmutable::now()->addHours(2));

    expect(InsightAlert::query()->where('type', 'after_hours_bulk')->count())->toBe(1);
});

it('flags a negative balance, resolves it when the balance recovers, and flags overdue recurring rules', function () {
    [$u, $b, $book, $a] = p10Ledger();
    p10Entry($u, $b, $book, 'out', '120', today()->toDateString());
    $svc = app(AnomalyService::class);

    expect($svc->scan($b))->toBeGreaterThanOrEqual(1)->and(InsightAlert::query()->where('type', 'negative_balance')->where('status', 'open')->count())->toBe(1);

    p10Entry($u, $b, $book, 'in', '500', today()->toDateString());
    $svc->scan($b);
    expect(InsightAlert::query()->where('type', 'negative_balance')->first()->status)->toBe('resolved');

    $rule = app(RecurringService::class)->create($b, $u, $book, ['name' => 'Rent', 'kind' => 'entry', 'template' => ['type' => 'out', 'amount' => '1'], 'frequency' => 'monthly', 'interval' => 1, 'starts_on' => today()->toDateString(), 'auto_post' => true, 'catch_up' => 'skip']);
    RecurringRule::query()->whereKey($rule->id)->update(['next_run_on' => today()->subDays(10)->toDateString()]);
    $svc->scan($b);

    expect(InsightAlert::query()->where('type', 'recurring_overdue')->count())->toBe(1);
});

it('runs the nightly command and stores alerts and forecasts', function () {
    [$u, $b, $book] = p10Ledger();
    p10Entry($u, $b, $book, 'out', '50', today()->toDateString());

    $this->artisan('insights:run')->assertSuccessful();
    expect(InsightAlert::query()->where('type', 'negative_balance')->count())->toBe(1)->and(ForecastSnapshot::query()->count())->toBe(3);
});

it('keeps alerts private to their business', function () {
    [$u, $b, $book] = p10Ledger();
    p10Entry($u, $b, $book, 'out', '50', today()->toDateString());
    app(AnomalyService::class)->scan($b);
    $alert = InsightAlert::query()->firstOrFail();

    [$other, $ob] = p10Ledger();
    Sanctum::actingAs($other);
    $this->patchJson(p10Url($ob, "insights/alerts/{$alert->ulid}"), ['status' => 'dismissed'])->assertNotFound();
    $this->getJson(p10Url($ob, 'insights/alerts'))->assertOk()->assertJsonCount(0, 'data');
    Cache::flush();
});
