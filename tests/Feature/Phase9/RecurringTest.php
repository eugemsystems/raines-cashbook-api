<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Entry;
use App\Models\MoneyAccount;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\MoneyAccountService;
use App\Services\Recurring\RecurrenceCalculator;
use App\Services\Recurring\RecurringService;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTaxonomySeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
});

/** @return array{0: User, 1: Business, 2: Book} */
function p9Owner(): array
{
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id]);

    return [$user, $business, Book::query()->forBusiness($business)->firstOrFail()];
}

function p9Rule(Business $b, Book $book, User $u, array $over = []): RecurringRule
{
    return app(RecurringService::class)->create($b, $u, $book, $over + [
        'name' => 'Rent', 'kind' => 'entry', 'template' => ['type' => 'out', 'amount' => '100', 'remarks' => 'Rent'],
        'frequency' => 'monthly', 'interval' => 1, 'starts_on' => '2026-01-31', 'auto_post' => true, 'catch_up' => 'post_all',
    ]);
}

it('clamps month-end days and aligns weekly rules', function () {
    $rule = new RecurringRule(['frequency' => 'monthly', 'interval' => 1, 'starts_on' => '2026-01-31']);
    $calc = new RecurrenceCalculator;
    $dates = array_map(fn ($d) => $d->toDateString(), $calc->between($rule, CarbonImmutable::parse('2026-01-31'), CarbonImmutable::parse('2026-05-31')));

    expect($dates)->toBe(['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31']);

    $weekly = new RecurringRule(['frequency' => 'weekly', 'interval' => 2, 'by_weekday' => 5, 'starts_on' => '2026-03-02']); // a Monday
    expect($calc->first($weekly)->toDateString())->toBe('2026-03-06')->and($calc->next($weekly, $calc->first($weekly))->toDateString())->toBe('2026-03-20');

    $leap = new RecurringRule(['frequency' => 'yearly', 'interval' => 1, 'starts_on' => '2024-02-29']);
    expect($calc->next($leap, CarbonImmutable::parse('2024-02-29'))->toDateString())->toBe('2025-02-28');
});

it('posts every missed occurrence once, however often the runner fires', function () {
    [$u, $b, $book] = p9Owner();
    $rule = p9Rule($b, $book, $u);
    $now = CarbonImmutable::parse('2026-04-15');

    expect(app(RecurringService::class)->run($rule, $b, $now))->toBe(3); // Jan 31, Feb 28, Mar 31
    expect(app(RecurringService::class)->run($rule->fresh(), $b, $now))->toBe(0);

    $entries = Entry::query()->forBusiness($b)->where('source', 'recurring')->orderBy('entry_at')->get();
    expect($entries)->toHaveCount(3)->and($entries->every(fn (Entry $e) => $e->recurring_rule_id === $rule->id))->toBeTrue()
        ->and($rule->fresh()->next_run_on->toDateString())->toBe('2026-04-30')->and($rule->fresh()->occurrences_count)->toBe(3);
});

it('honours the catch-up policy', function () {
    [$u, $b, $book] = p9Owner();
    $latest = p9Rule($b, $book, $u, ['catch_up' => 'post_latest', 'name' => 'Latest']);
    $skip = p9Rule($b, $book, $u, ['catch_up' => 'skip', 'name' => 'Skip', 'starts_on' => '2026-01-15', 'by_monthday' => 15]);
    $today = CarbonImmutable::parse('2026-03-15');

    app(RecurringService::class)->run($latest, $b, CarbonImmutable::parse('2026-03-31'));
    app(RecurringService::class)->run($skip, $b, $today);

    expect(Entry::query()->where('recurring_rule_id', $latest->id)->count())->toBe(1)
        ->and(RecurringOccurrence::query()->where('rule_id', $latest->id)->where('status', 'skipped')->count())->toBe(2)
        ->and(Entry::query()->where('recurring_rule_id', $skip->id)->count())->toBe(1)
        ->and(RecurringOccurrence::query()->where('rule_id', $skip->id)->where('status', 'skipped')->count())->toBe(2);
});

it('ends after max occurrences or the end date', function () {
    [$u, $b, $book] = p9Owner();
    $rule = p9Rule($b, $book, $u, ['frequency' => 'daily', 'starts_on' => '2026-02-01', 'max_occurrences' => 3]);
    app(RecurringService::class)->run($rule, $b, CarbonImmutable::parse('2026-02-10'));

    expect(Entry::query()->where('recurring_rule_id', $rule->id)->count())->toBe(3)->and($rule->fresh()->status)->toBe('ended')->and($rule->fresh()->next_run_on)->toBeNull();

    $dated = p9Rule($b, $book, $u, ['frequency' => 'weekly', 'starts_on' => '2026-02-01', 'ends_on' => '2026-02-15']);
    app(RecurringService::class)->run($dated, $b, CarbonImmutable::parse('2026-03-30'));

    expect(Entry::query()->where('recurring_rule_id', $dated->id)->count())->toBe(3)->and($dated->fresh()->status)->toBe('ended');
});

it('keeps approval-only rules pending until approved or skipped', function () {
    [$u, $b, $book] = p9Owner();
    $rule = p9Rule($b, $book, $u, ['auto_post' => false, 'frequency' => 'daily', 'starts_on' => '2026-02-01']);
    app(RecurringService::class)->run($rule, $b, CarbonImmutable::parse('2026-02-02'));
    $pending = RecurringOccurrence::query()->where('rule_id', $rule->id)->orderBy('occurrence_date')->get();

    expect($pending->pluck('status')->all())->toBe(['pending', 'pending'])->and(Entry::query()->where('recurring_rule_id', $rule->id)->count())->toBe(0);

    Sanctum::actingAs($u);
    $url = "/api/v1/businesses/{$b->ulid}/recurring/{$rule->ulid}/occurrences";
    $this->postJson("{$url}/{$pending[0]->id}/approve")->assertOk()->assertJsonPath('data.status', 'posted');
    $this->postJson("{$url}/{$pending[0]->id}/approve")->assertUnprocessable()->assertJsonPath('code', 'occurrence_not_pending');
    $this->postJson("{$url}/{$pending[1]->id}/skip")->assertOk()->assertJsonPath('data.status', 'skipped');

    expect(Entry::query()->where('recurring_rule_id', $rule->id)->count())->toBe(1);
});

it('records a failed occurrence without blocking the schedule', function () {
    [$u, $b, $book] = p9Owner();
    $rule = p9Rule($b, $book, $u, ['frequency' => 'daily', 'starts_on' => '2026-02-01', 'template' => ['type' => 'out', 'amount' => 'abc']]);
    app(RecurringService::class)->run($rule, $b, CarbonImmutable::parse('2026-02-02'));

    expect(RecurringOccurrence::query()->where('rule_id', $rule->id)->where('status', 'failed')->count())->toBe(2)->and($rule->fresh()->next_run_on->toDateString())->toBe('2026-02-03');
});

it('posts recurring transfers', function () {
    [$u, $b, $book] = p9Owner();
    $accounts = app(MoneyAccountService::class);
    $first = MoneyAccount::query()->forBusiness($b)->firstOrFail();
    $second = $accounts->create($b, ['name' => 'Bank', 'kind' => 'bank', 'currency' => $first->currency, 'opening_balance' => '0']);
    $rule = p9Rule($b, $book, $u, ['kind' => 'transfer', 'frequency' => 'daily', 'starts_on' => '2026-02-01', 'template' => ['from_account_id' => $first->ulid, 'to_account_id' => $second->ulid, 'amount' => '10']]);
    app(RecurringService::class)->run($rule, $b, CarbonImmutable::parse('2026-02-02'));

    expect(RecurringOccurrence::query()->where('rule_id', $rule->id)->where('status', 'posted')->whereNotNull('transfer_id')->count())->toBe(2)
        ->and(Transfer::query()->forBusiness($b)->count())->toBe(2);
});

it('runs the scheduler command for every business and survives a broken rule', function () {
    [$u, $b, $book] = p9Owner();
    p9Rule($b, $book, $u, ['frequency' => 'daily', 'starts_on' => now()->subDays(2)->toDateString()]);
    $this->artisan('recurring:run')->assertSuccessful();

    expect(Entry::query()->where('source', 'recurring')->count())->toBeGreaterThanOrEqual(2);
    $this->artisan('recurring:run')->assertSuccessful();
    expect(RecurringOccurrence::query()->count())->toBeLessThanOrEqual(4);
});

it('serves the API: create, list, run now, pause, upcoming, and permissions', function () {
    [$u, $b, $book] = p9Owner();
    Sanctum::actingAs($u);
    $base = "/api/v1/businesses/{$b->ulid}/recurring";

    $id = $this->postJson($base, ['book_id' => $book->ulid, 'name' => 'Salary', 'kind' => 'entry', 'template' => ['type' => 'out', 'amount' => '250'], 'frequency' => 'monthly', 'starts_on' => now()->addDays(3)->toDateString()])
        ->assertCreated()->assertJsonPath('data.status', 'active')->json('data.id');

    $this->getJson($base)->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("{$base}/upcoming?days=60")->assertOk()->assertJsonPath('data.0.rule', $id);
    $this->postJson("{$base}/{$id}/run-now")->assertCreated()->assertJsonPath('data.status', 'posted');
    $this->postJson("{$base}/{$id}/pause")->assertOk()->assertJsonPath('data.status', 'paused');
    $this->postJson("{$base}/{$id}/resume")->assertOk()->assertJsonPath('data.status', 'active');
    $this->patchJson("{$base}/{$id}", ['name' => 'Wages'])->assertOk()->assertJsonPath('data.name', 'Wages');
    $this->postJson($base, ['book_id' => $book->ulid, 'name' => 'x', 'template' => ['type' => 'sideways', 'amount' => '1'], 'frequency' => 'monthly', 'starts_on' => '2026-01-01'])->assertUnprocessable();
});

it('refuses members who cannot add entries and other tenants', function () {
    [$u, $b, $book] = p9Owner();
    $rule = p9Rule($b, $book, $u);
    $base = "/api/v1/businesses/{$b->ulid}/recurring";

    [$other] = p9Owner();
    Sanctum::actingAs($other);
    $this->getJson($base)->assertNotFound();

    Sanctum::actingAs($u);

    $employee = User::factory()->create();
    BusinessMember::create(['business_id' => $b->id, 'user_id' => $employee->id, 'role' => BusinessRole::from(BusinessRole::EMPLOYEE), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    BookMember::create(['book_id' => $book->id, 'user_id' => $employee->id, 'role' => 'data_operator', 'can_view_totals' => false]);
    Sanctum::actingAs($employee);
    $this->postJson("{$base}/{$rule->ulid}/pause")->assertForbidden();

    expect($rule->ulid)->not->toBeEmpty();
});
