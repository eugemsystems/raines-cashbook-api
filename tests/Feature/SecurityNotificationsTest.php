<?php

use App\Models\Role;
use App\Models\User;
use App\Notifications\Security\AccountStatusChanged;
use App\Notifications\Security\EmailAddressChanged;
use App\Notifications\Security\NewDeviceLogin;
use App\Notifications\Security\TwoFactorAuthenticationToggled;
use App\UserStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify as FortifyFacade;
use PragmaRX\Google2FA\Google2FA;

// Named distinctly from other test files' identical helpers — Pest test
// files share one global function/const namespace.
const SECURITY_NOTIFICATIONS_REFERER = ['Referer' => 'http://localhost'];

function securityNotificationsConfirmSession(): array
{
    return ['auth.password_confirmed_at' => now()->unix()];
}

test('a login from a brand new IP sends a new-device notification', function () {
    Notification::fake();
    $user = User::factory()->create(['password' => 'password']);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'], SECURITY_NOTIFICATIONS_REFERER)
        ->assertOk();

    Notification::assertSentTo($user, NewDeviceLogin::class);
});

test('a login from a previously-seen IP does not send another new-device notification', function () {
    Notification::fake();
    $user = User::factory()->create(['password' => 'password']);

    // Simulates a prior session from this IP — Laravel's test client
    // never runs the terminate() phase that persists a real session row
    // mid-test, so a real second postJson() call can't exercise this;
    // seeding the row directly tests the same "have we seen this
    // IP before" query LoginNotificationService actually runs.
    DB::table('sessions')->insert([
        'id' => (string) Str::random(40),
        'user_id' => $user->id,
        'ip_address' => '203.0.113.9',
        'user_agent' => 'previous-session',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->subDay()->timestamp,
    ]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'], SECURITY_NOTIFICATIONS_REFERER)
        ->assertOk();

    Notification::assertNotSentTo($user, NewDeviceLogin::class);
});

test('a bearer-token client is fingerprinted by device rather than IP', function () {
    Notification::fake();
    $user = User::factory()->create(['password' => 'password']);

    $this->withHeaders(['User-Agent' => 'FlutterApp/1.0'])
        ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk();

    Notification::assertSentTo($user, NewDeviceLogin::class);

    Notification::fake();

    // Same device (User-Agent), different network — still not "new".
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.4'])
        ->withHeaders(['User-Agent' => 'FlutterApp/1.0'])
        ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk();

    Notification::assertNotSentTo($user, NewDeviceLogin::class);
});

test('changing email address notifies both the old and new address', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'old@example.com']);

    $this->actingAs($user)->putJson('/api/v1/profile', [
        'name' => $user->name,
        'email' => 'new@example.com',
    ])->assertOk();

    Notification::assertSentTo($user, EmailAddressChanged::class);
    Notification::assertSentOnDemand(
        EmailAddressChanged::class,
        fn (EmailAddressChanged $notification, array $channels, object $notifiable) => $notifiable->routes['mail'] === 'old@example.com',
    );
});

test('confirming two-factor sends an enabled notification, disabling sends a disabled notification', function () {
    Role::findOrCreate('super-admin');
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(securityNotificationsConfirmSession())
        ->postJson('/api/v1/auth/two-factor', [], SECURITY_NOTIFICATIONS_REFERER);
    $user->refresh();

    $secretKey = FortifyFacade::currentEncrypter()->decrypt($user->two_factor_secret);
    $validCode = app(Google2FA::class)->getCurrentOtp($secretKey);

    Notification::fake();

    $this->actingAs($user)
        ->withSession(securityNotificationsConfirmSession())
        ->postJson('/api/v1/auth/two-factor/confirm', ['code' => $validCode], SECURITY_NOTIFICATIONS_REFERER)
        ->assertNoContent();

    Notification::assertSentTo(
        $user,
        fn (TwoFactorAuthenticationToggled $notification) => $notification->toMail($user)->subject === 'Two-factor authentication enabled',
    );

    Notification::fake();

    $this->actingAs($user)
        ->withSession(securityNotificationsConfirmSession())
        ->deleteJson('/api/v1/auth/two-factor', [], SECURITY_NOTIFICATIONS_REFERER)
        ->assertNoContent();

    Notification::assertSentTo(
        $user,
        fn (TwoFactorAuthenticationToggled $notification) => $notification->toMail($user)->subject === 'Two-factor authentication disabled',
    );
});

test('suspending and blocking a user each send an account status notification', function () {
    Notification::fake();
    Role::findOrCreate('super-admin');
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create(['status' => UserStatus::Active]);

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/suspend")->assertOk();
    Notification::assertSentTo($target, AccountStatusChanged::class);

    Notification::fake();
    $target2 = User::factory()->create(['status' => UserStatus::Active]);

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target2->id}/block")->assertOk();
    Notification::assertSentTo($target2, AccountStatusChanged::class);
});
