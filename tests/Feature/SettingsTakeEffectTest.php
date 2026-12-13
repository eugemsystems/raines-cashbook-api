<?php

use App\Models\Setting;
use App\Models\User;
use App\Notifications\Channels\SlackWebhookChannel;
use App\Notifications\Security\AccountStatusChanged;
use App\Providers\SettingsServiceProvider;
use App\Services\NotificationChannelResolver;
use App\Services\UserLifecycleService;
use App\UserStatus;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * Saving a setting is only half the job — these trace each one through to
 * the behaviour it is supposed to change, the way the next request sees it
 * (SettingsServiceProvider re-applies the saved values on every boot).
 */
function nextRequest(): void
{
    (new SettingsServiceProvider(app()))->boot();
    Mail::purge();
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('secret')]);
    $this->admin->assignRole('super-admin');
});

test('saved mail settings change the SMTP transport the app actually sends through', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/settings/system', ['mail' => [
        'host' => 'smtp.saved.example',
        'port' => 2465,
        'username' => 'mailer-user',
        'password' => 'mailer-pass',
        'from_address' => 'noreply@saved.example',
        'from_name' => 'Saved Sender',
    ]])->assertOk();

    nextRequest();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.saved.example')
        ->and((int) config('mail.mailers.smtp.port'))->toBe(2465)
        ->and(config('mail.mailers.smtp.username'))->toBe('mailer-user')
        ->and(config('mail.mailers.smtp.password'))->toBe('mailer-pass')
        ->and(config('mail.from.address'))->toBe('noreply@saved.example')
        ->and(config('mail.from.name'))->toBe('Saved Sender');

    expect((string) Mail::mailer('smtp')->getSymfonyTransport())->toContain('smtp.saved.example:2465');
});

test('changing a saved mail value replaces the earlier one', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/settings/system', ['mail' => ['host' => 'first.example']])->assertOk();
    $this->actingAs($this->admin)->putJson('/api/v1/settings/system', ['mail' => ['host' => 'second.example']])->assertOk();

    nextRequest();

    expect(config('mail.mailers.smtp.host'))->toBe('second.example');
});

test('the test email button reports success when the mailer accepts the message', function () {
    $response = $this->actingAs($this->admin)
        ->postJson('/api/v1/settings/system/communications/email/test', ['to' => 'inbox@example.com'])
        ->assertOk();

    expect($response->json('data.ok'))->toBeTrue()
        ->and($response->json('data.message'))->toContain('inbox@example.com');
});

test('the test email button defaults to the signed-in admin', function () {
    $response = $this->actingAs($this->admin)->postJson('/api/v1/settings/system/communications/email/test')->assertOk();

    expect($response->json('data.message'))->toContain($this->admin->email);
});

test('the test email button reports the real error when SMTP cannot be reached', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    Mail::purge();

    $response = $this->actingAs($this->admin)->postJson('/api/v1/settings/system/communications/email/test')->assertOk();

    expect($response->json('data.ok'))->toBeFalse()
        ->and($response->json('data.message'))->toContain('Could not send through smtp://127.0.0.1:1');
});

test('the test email button rejects an invalid address', function () {
    $this->actingAs($this->admin)
        ->postJson('/api/v1/settings/system/communications/email/test', ['to' => 'nope'])
        ->assertUnprocessable();
});

test('a relay test sends one real message and reports success', function () {
    Http::fake();
    Setting::set('communications.slack_webhook_url', 'https://hooks.slack.test/abc');

    $response = $this->actingAs($this->admin)->postJson('/api/v1/settings/system/communications/slack/test')->assertOk();

    expect($response->json('data.ok'))->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://hooks.slack.test/abc' && str_contains($request['text'], 'Test message'));
});

test('a relay test tells the admin when the service rejects the credentials', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);
    Setting::set('communications.telegram_bot_token', 'bad-token');
    Setting::set('communications.telegram_chat_id', '-1');

    $response = $this->actingAs($this->admin)->postJson('/api/v1/settings/system/communications/telegram/test')->assertOk();

    expect($response->json('data.ok'))->toBeFalse()
        ->and($response->json('data.message'))->toContain('rejected')->toContain('401')->toContain('Unauthorized');
});

test('a relay test reports an unreachable service', function () {
    Http::fake(fn () => throw new ConnectionException('Could not resolve host'));
    Setting::set('communications.slack_webhook_url', 'https://hooks.slack.test/abc');

    $response = $this->actingAs($this->admin)->postJson('/api/v1/settings/system/communications/slack/test')->assertOk();

    expect($response->json('data.ok'))->toBeFalse()
        ->and($response->json('data.message'))->toContain('Could not reach Slack');
});

test('a relay test on an incomplete configuration says what is missing and sends nothing', function () {
    Http::fake();
    Setting::set('communications.sms_account_sid', 'AC123');

    $response = $this->actingAs($this->admin)->postJson('/api/v1/settings/system/communications/sms/test')->assertOk();

    expect($response->json('data.ok'))->toBeFalse()->and($response->json('data.message'))->toContain('fully configured');
    Http::assertNothingSent();
});

test('testing a switched-off relay works but warns it is off', function () {
    Http::fake();
    Setting::set('communications.slack_webhook_url', 'https://hooks.slack.test/abc');

    $message = $this->actingAs($this->admin)->postJson('/api/v1/settings/system/communications/slack/test')->json('data.message');

    expect($message)->toContain('switched off');
});

test('only someone with core.communications.manage can send relay test messages', function () {
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->postJson('/api/v1/settings/system/communications/email/test')->assertForbidden();
    $this->actingAs($this->admin)->postJson('/api/v1/settings/system/communications/fax/test')->assertNotFound();
});

test('turning email off removes mail from real notifications, turning it on restores it', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->actingAs($this->admin)->putJson('/api/v1/settings/system', ['communications' => ['email_enabled' => false]])->assertOk();
    $user->notify(new AccountStatusChanged(UserStatus::Suspended));
    Notification::assertSentTo($user, AccountStatusChanged::class, fn ($notification, array $channels) => ! in_array('mail', $channels, true) && in_array('database', $channels, true));

    $this->actingAs($this->admin)->putJson('/api/v1/settings/system', ['communications' => ['email_enabled' => true]])->assertOk();
    $user->notify(new AccountStatusChanged(UserStatus::Blocked));
    Notification::assertSentTo($user, AccountStatusChanged::class, fn ($notification, array $channels) => in_array('mail', $channels, true));
});

test('turning a relay on starts posting real notifications and turning it off stops them', function () {
    Http::fake();
    $user = User::factory()->create();

    $this->actingAs($this->admin)->putJson('/api/v1/settings/system', ['communications' => [
        'slack_enabled' => true,
        'slack_webhook_url' => 'https://hooks.slack.test/abc',
    ]])->assertOk();

    expect(app(NotificationChannelResolver::class)->securityNotificationChannels())->toContain(SlackWebhookChannel::class);
    $user->notify(new AccountStatusChanged(UserStatus::Suspended));
    Http::assertSentCount(1);

    $this->actingAs($this->admin)->putJson('/api/v1/settings/system', ['communications' => ['slack_enabled' => false]])->assertOk();

    expect(app(NotificationChannelResolver::class)->securityNotificationChannels())->not->toContain(SlackWebhookChannel::class);
    $user->notify(new AccountStatusChanged(UserStatus::Blocked));
    Http::assertSentCount(1);
});

test('a relay outage never breaks the action that triggered the notification', function () {
    Http::fake(fn () => throw new ConnectionException('down'));
    Setting::set('communications.slack_enabled', '1');
    Setting::set('communications.slack_webhook_url', 'https://hooks.slack.test/abc');
    $user = User::factory()->create();

    $user->notify(new AccountStatusChanged(UserStatus::Suspended));

    expect($user->notifications()->count())->toBe(1);
});

test('saved OAuth credentials reach the Socialite config', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/settings/system', ['services' => [
        'google' => ['client_id' => 'google-id', 'client_secret' => 'google-secret'],
        'github' => ['client_id' => 'github-id', 'client_secret' => 'github-secret'],
    ]])->assertOk();

    nextRequest();

    expect(config('services.google.client_id'))->toBe('google-id')
        ->and(config('services.google.client_secret'))->toBe('google-secret')
        ->and(config('services.github.client_id'))->toBe('github-id')
        ->and(config('services.github.client_secret'))->toBe('github-secret');
});

test('saving a reCAPTCHA secret makes login require the challenge', function () {
    $user = User::factory()->create(['password' => 'password', 'status' => UserStatus::Active]);
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    auth()->guard('web')->logout();

    $this->actingAs($this->admin)->putJson('/api/v1/settings/system', ['services' => ['recaptcha' => ['secret_key' => 'recaptcha-secret']]])->assertOk();
    nextRequest();

    expect(config('services.recaptcha.secret_key'))->toBe('recaptcha-secret');

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('recaptcha_token');
});

test('the saved account-deletion grace period is what the lifecycle service uses', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/settings/system', ['compliance' => ['deletion_grace_period_days' => 5]])->assertOk();

    nextRequest();

    expect(app(UserLifecycleService::class)->deletionGracePeriodDays())->toBe(5);
});

test('common encryption names are translated to the schemes the mailer understands', function (string $typed, string $scheme) {
    $this->actingAs($this->admin)->putJson('/api/v1/settings/system', ['mail' => ['encryption' => $typed]])->assertOk();

    nextRequest();

    expect(config('mail.mailers.smtp.scheme'))->toBe($scheme);
})->with([['tls', 'smtp'], ['TLS', 'smtp'], ['starttls', 'smtp'], ['ssl', 'smtps'], ['smtps', 'smtps'], ['smtp', 'smtp']]);
