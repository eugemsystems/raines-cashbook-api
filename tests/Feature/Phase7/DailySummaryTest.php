<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BusinessMember;
use App\Models\User;
use App\Notifications\DailySummaryNotification;
use App\Services\Businesses\BusinessProvisioner;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function dsSetup(): array
{
    Date::setTestNow('2026-12-10 10:00:00'); // 12:00 in Harare
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Evening '.$user->id]);
    $business->forceFill(['timezone' => 'Africa/Harare', 'currency' => 'USD'])->save();
    Sanctum::actingAs($user);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $api = "/api/v1/businesses/{$business->ulid}";
    $entry = fn (string $type, string $amount, string $at) => test()->postJson("{$api}/books/{$book->ulid}/entries", [
        'type' => $type, 'amount' => $amount, 'entry_at' => $at,
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    return [$user, $business, $api, $entry];
}

it('sends the owner the day once, after the chosen hour on the business clock', function () {
    Notification::fake();
    [$user, , $api, $entry] = dsSetup();
    $entry('in', '1250', '2026-12-10 09:00:00');
    $entry('out', '40.50', '2026-12-10 10:00:00');
    $entry('in', '999', '2026-12-09 23:30:00'); // yesterday

    $this->putJson("{$api}/daily-summary", ['hour' => 18, 'skip_quiet' => true])->assertOk()
        ->assertJsonPath('data.hour', 18)->assertJsonPath('data.recipient.email', $user->email)
        ->assertJsonPath('data.preview.lines.0', 'Money in: USD 1,250.00');

    $this->artisan('summaries:send-daily')->assertSuccessful();
    Notification::assertNothingSent();

    Date::setTestNow('2026-12-10 16:05:00'); // 18:05 in Harare
    $this->artisan('summaries:send-daily')->assertSuccessful();
    $this->artisan('summaries:send-daily')->assertSuccessful();
    Notification::assertSentToTimes($user, DailySummaryNotification::class, 1);
    Notification::assertSentTo($user, DailySummaryNotification::class, function (DailySummaryNotification $n) use ($user) {
        expect($n->subject)->toContain('in USD 1,250.00, out USD 40.50')
            ->and($n->lines)->toContain('Up on the day: USD 1,209.50', 'Entries recorded: 2')
            ->and((string) $n->toMail($user)->render())->toContain('Money out: USD 40.50');

        return true;
    });
});

it('stays silent on a quiet day unless asked, and when switched off', function () {
    Notification::fake();
    [$user, , $api] = dsSetup();
    Date::setTestNow('2026-12-10 18:00:00');

    $this->putJson("{$api}/daily-summary", ['hour' => 18, 'skip_quiet' => true])->assertOk();
    $this->artisan('summaries:send-daily');
    Notification::assertNothingSent();

    Date::setTestNow('2026-12-11 18:00:00');
    $this->putJson("{$api}/daily-summary", ['hour' => 18, 'skip_quiet' => false])->assertOk();
    $this->artisan('summaries:send-daily');
    Notification::assertSentToTimes($user, DailySummaryNotification::class, 1);

    Date::setTestNow('2026-12-12 18:00:00');
    $this->putJson("{$api}/daily-summary", ['hour' => null, 'skip_quiet' => false])->assertOk()->assertJsonPath('data.hour', null);
    $this->artisan('summaries:send-daily');
    Notification::assertSentToTimes($user, DailySummaryNotification::class, 1);
});

it('keeps the figures from employees and lets only admins change the setting', function () {
    [, $business, $api] = dsSetup();
    $as = function (BusinessRole $role) use ($business) {
        $user = User::factory()->create();
        BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $user->id, 'role' => $role->value, 'status' => MemberStatus::Active->value]);
        Sanctum::actingAs($user);
    };

    $as(BusinessRole::from(BusinessRole::EMPLOYEE));
    $this->getJson("{$api}/daily-summary")->assertForbidden();
    $as(BusinessRole::from(BusinessRole::ACCOUNTANT));
    $this->getJson("{$api}/daily-summary")->assertOk();
    $this->putJson("{$api}/daily-summary", ['hour' => 18, 'skip_quiet' => true])->assertForbidden();
    $this->postJson("{$api}/daily-summary/test")->assertForbidden();
});
