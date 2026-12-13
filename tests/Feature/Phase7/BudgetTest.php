<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Category;
use App\Models\User;
use App\Notifications\DailySummaryNotification;
use App\Services\Businesses\BusinessProvisioner;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function bgSetup(): array
{
    Date::setTestNow('2026-12-10 10:00:00');
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Budget '.$user->id]);
    $business->forceFill(['timezone' => 'Africa/Harare', 'currency' => 'USD'])->save();
    Sanctum::actingAs($user);
    $api = "/api/v1/businesses/{$business->ulid}";
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $category = fn (string $name, string $kind = 'out', ?int $parent = null) => Category::query()->create(['business_id' => $business->id, 'name' => $name, 'kind' => $kind, 'parent_id' => $parent]);
    $spend = fn (Category $c, string $amount, string $at = '2026-12-05 09:00:00') => test()->postJson("{$api}/books/{$book->ulid}/entries", [
        'type' => 'out', 'amount' => $amount, 'entry_at' => $at, 'category_id' => $c->ulid,
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    return [$user, $business, $api, $category, $spend];
}

it('measures a month of spending against each limit and warns before and after it is passed', function () {
    [, , $api, $category, $spend] = bgSetup();
    $fuel = $category('Fuel');
    $food = $category('Food');
    $diesel = $category('Diesel', 'out', $fuel->id);

    $this->putJson("{$api}/budgets/{$fuel->ulid}", ['amount' => '500'])->assertOk()->assertJsonPath('data.budgets.0.state', 'ok');
    $this->putJson("{$api}/budgets/{$food->ulid}", ['amount' => '100', 'warn_at' => 90])->assertOk();

    $spend($fuel, '300');
    $spend($diesel, '110'); // sub-categories count towards the parent
    $spend($fuel, '999', '2026-11-30 22:30:00'); // 00:30 on 1 Dec in Harare is December, 22:30 UTC on the 30th is not
    $spend($food, '85');
    $spend($fuel, '400', '2026-11-20 09:00:00');

    $rows = collect($this->getJson("{$api}/budgets")->assertOk()->assertJsonPath('data.month', '2026-12')->json('data.budgets'))->keyBy('category.name');
    expect($rows['Fuel']['spent']['amount_minor'])->toBe(41000)->and($rows['Fuel']['percent'])->toBe(82)->and($rows['Fuel']['state'])->toBe('warning')
        ->and($rows['Fuel']['left']['formatted'])->toBe('90.00')
        ->and($rows['Food']['state'])->toBe('ok')->and($rows['Food']['percent'])->toBe(85);

    $spend($food, '20');
    $this->getJson("{$api}/budgets")->assertJsonPath('data.budgets.0.category.name', 'Food')->assertJsonPath('data.budgets.0.state', 'over');
    $this->getJson("{$api}/budgets?month=2026-11")->assertOk()->assertJsonPath('data.budgets.0.category.name', 'Fuel')->assertJsonPath('data.budgets.0.state', 'over');
    $this->getJson("{$api}/budgets?month=nope")->assertUnprocessable();

    $this->deleteJson("{$api}/budgets/{$food->ulid}")->assertNoContent();
    expect($this->getJson("{$api}/budgets")->json('data.budgets'))->toHaveCount(1);
});

it('only takes limits on spending categories, above zero', function () {
    [, , $api, $category] = bgSetup();
    $sales = $category('Sales', 'in');

    $this->putJson("{$api}/budgets/{$sales->ulid}", ['amount' => '10'])->assertUnprocessable()->assertJsonValidationErrors('category');
    $this->putJson("{$api}/budgets/{$category('Rent')->ulid}", ['amount' => '0'])->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->putJson("{$api}/budgets/{$category('Rates')->ulid}", ['amount' => '12abc'])->assertUnprocessable();
    $this->putJson("{$api}/budgets/".Str::lower((string) Str::ulid()), ['amount' => '10'])->assertNotFound();
});

it('keeps limits private to those who see totals, and lets only managers set them', function () {
    [, $business, $api, $category] = bgSetup();
    $rent = $category('Rent');
    $as = function (BusinessRole $role) use ($business) {
        $user = User::factory()->create();
        BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $user->id, 'role' => $role->value, 'status' => MemberStatus::Active->value]);
        Sanctum::actingAs($user);
    };

    $as(BusinessRole::from(BusinessRole::EMPLOYEE));
    $this->getJson("{$api}/budgets")->assertForbidden();
    $this->putJson("{$api}/budgets/{$rent->ulid}", ['amount' => '10'])->assertForbidden();

    $other = User::factory()->create();
    $mine = app(BusinessProvisioner::class)->create($other, ['name' => 'Other '.$other->id]);
    Sanctum::actingAs($other);
    $this->putJson("/api/v1/businesses/{$mine->ulid}/budgets/{$rent->ulid}", ['amount' => '10'])->assertNotFound();

    $as(BusinessRole::from(BusinessRole::ACCOUNTANT));
    $this->putJson("{$api}/budgets/{$rent->ulid}", ['amount' => '10'])->assertOk();
});

it('puts overspent categories in the evening summary', function () {
    Notification::fake();
    [$user, $business, $api, $category, $spend] = bgSetup();
    $fuel = $category('Fuel');
    $this->putJson("{$api}/budgets/{$fuel->ulid}", ['amount' => '100'])->assertOk();
    $spend($fuel, '120', '2026-12-10 09:00:00');
    $this->putJson("{$api}/daily-summary", ['hour' => 18, 'skip_quiet' => true])->assertOk();

    Date::setTestNow('2026-12-10 16:00:00');
    $this->artisan('summaries:send-daily')->assertSuccessful();
    Notification::assertSentTo($user, DailySummaryNotification::class, fn (DailySummaryNotification $n) => in_array('Over budget this month: Fuel USD 120.00 of USD 100.00', $n->lines, true));
    expect(Business::query()->count())->toBeGreaterThan(0);
});
