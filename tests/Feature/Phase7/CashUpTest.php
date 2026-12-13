<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\BusinessMember;
use App\Models\PaymentMode;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function cuSetup(): array
{
    Date::setTestNow('2026-12-10 15:00:00');
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Till '.$user->id]);
    $business->forceFill(['timezone' => 'Africa/Harare'])->save();
    Sanctum::actingAs($user);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $api = "/api/v1/businesses/{$business->ulid}/books/{$book->ulid}";
    // The test database has no starter templates, so the two payment modes are made here.
    $cash = PaymentMode::query()->firstOrCreate(['business_id' => $business->id, 'name' => 'Cash']);
    $other = PaymentMode::query()->firstOrCreate(['business_id' => $business->id, 'name' => 'EcoCash']);
    $entry = fn (string $type, string $amount, string $at, ?string $mode) => test()->postJson("{$api}/entries", array_filter([
        'type' => $type, 'amount' => $amount, 'entry_at' => $at, 'payment_mode_id' => $mode,
    ]), ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $save = fn (array $body) => test()->postJson("{$api}/cash-ups", $body, ['Idempotency-Key' => (string) Str::uuid()]);

    return [$business, $book, $api, $cash->ulid, $other->ulid, $entry, $save];
}

it('compares the cash expected with the cash counted and carries the rest to the next day', function () {
    [, , $api, $cash, $other, $entry, $save] = cuSetup();
    $entry('in', '100', '2026-12-09 00:30:00', $cash); // just after midnight in Harare belongs to the 9th
    $entry('in', '40', '2026-12-09 12:00:00', null);
    $entry('in', '500', '2026-12-09 12:00:00', $other); // not in the till
    $entry('out', '15', '2026-12-09 18:00:00', $cash);
    $entry('in', '7', '2026-12-10 09:00:00', $cash);

    $this->getJson("{$api}/cash-ups?date=2026-12-09")->assertOk()
        ->assertJsonPath('data.preview.cash_in.amount_minor', 14000)
        ->assertJsonPath('data.preview.expected.amount_minor', 12500);

    $save(['day' => '2026-12-09', 'opening' => '20', 'counted' => '140', 'collected' => '100', 'collected_by' => 'Chipo'])->assertCreated()
        ->assertJsonPath('data.done.totals.expected.amount_minor', 14500)
        ->assertJsonPath('data.done.totals.difference.amount_minor', -500)
        ->assertJsonPath('data.done.closing.amount_minor', 4000)
        ->assertJsonPath('data.done.totals.changed', false);
    $save(['day' => '2026-12-09', 'counted' => '1'])->assertStatus(422)->assertJsonPath('code', 'cash_up_exists');
    $save(['day' => '2026-12-11', 'counted' => '1'])->assertUnprocessable();
    $save(['day' => '2026-12-10', 'counted' => '10', 'collected' => '11'])->assertUnprocessable();

    // The next day opens with what was left, and a late entry marks the earlier day.
    $this->getJson("{$api}/cash-ups")->assertJsonPath('data.date', '2026-12-10')->assertJsonPath('data.preview.opening.amount_minor', 4000)->assertJsonPath('data.preview.expected.amount_minor', 4700);
    $entry('in', '5', '2026-12-09 13:00:00', $cash);
    $id = $this->getJson("{$api}/cash-ups")->assertJsonPath('data.history.0.totals.changed', true)->json('data.history.0.id');

    $this->deleteJson("{$api}/cash-ups/{$id}")->assertNoContent();
    $save(['day' => '2026-12-09', 'counted' => '150'])->assertCreated();
});

it('lets an employee count without being told what to expect', function () {
    [$business, $book, $api, $cash, , $entry, $save] = cuSetup();
    $entry('in', '80', '2026-12-10 09:00:00', $cash);

    $employee = User::factory()->create();
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $employee->id, 'role' => BusinessRole::EMPLOYEE, 'status' => MemberStatus::Active->value]);
    BookMember::query()->create(['book_id' => $book->id, 'user_id' => $employee->id, 'role' => 'operator', 'can_view_totals' => false]);
    Sanctum::actingAs($employee);

    $this->getJson("{$api}/cash-ups")->assertOk()->assertJsonPath('data.can_see_totals', false)->assertJsonPath('data.preview', null);
    $save(['day' => '2026-12-10', 'counted' => '75', 'opening' => '999'])->assertCreated()
        ->assertJsonPath('data.done.counted.amount_minor', 7500)->assertJsonPath('data.done.totals', null);
    $this->deleteJson("{$api}/cash-ups/{$this->getJson("{$api}/cash-ups")->json('data.done.id')}")->assertForbidden();
});
