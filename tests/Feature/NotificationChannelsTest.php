<?php

use App\Models\Setting;
use App\Models\User;
use App\Notifications\Channels\SlackWebhookChannel;
use App\Notifications\Security\AccountStatusChanged;
use App\Notifications\Security\EmailAddressChanged;
use App\Services\NotificationChannelResolver;
use App\UserStatus;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

test('by default, only database and email are active channels', function () {
    $channels = app(NotificationChannelResolver::class)->securityNotificationChannels();

    expect($channels)->toBe(['database', 'mail']);
});

test('email can be turned off, leaving only database', function () {
    Setting::set('communications.email_enabled', '0');

    $channels = app(NotificationChannelResolver::class)->securityNotificationChannels();

    expect($channels)->toBe(['database']);
});

test('slack is not active until both enabled and a webhook url are set', function () {
    Setting::set('communications.slack_enabled', '1');
    $withoutUrl = app(NotificationChannelResolver::class)->securityNotificationChannels();
    expect($withoutUrl)->not->toContain(SlackWebhookChannel::class);

    Setting::set('communications.slack_webhook_url', 'https://hooks.slack.test/abc');
    $withUrl = app(NotificationChannelResolver::class)->securityNotificationChannels();
    expect($withUrl)->toContain(SlackWebhookChannel::class);
});

test('a security notification actually posts to the configured slack webhook', function () {
    Http::fake();
    Setting::set('communications.slack_enabled', '1');
    Setting::set('communications.slack_webhook_url', 'https://hooks.slack.test/abc');

    $user = User::factory()->create(['status' => UserStatus::Active]);
    $user->notify(new AccountStatusChanged(UserStatus::Suspended));

    Http::assertSent(function ($request) {
        return $request->url() === 'https://hooks.slack.test/abc'
            && str_contains($request['text'], 'suspended');
    });
});

test('a security notification sends an sms once all twilio fields are configured', function () {
    Http::fake();
    Setting::set('communications.sms_enabled', '1');
    Setting::set('communications.sms_account_sid', 'AC123');
    Setting::set('communications.sms_auth_token', 'secret-token');
    Setting::set('communications.sms_from_number', '+15550000000');
    Setting::set('communications.sms_to_number', '+15551111111');

    $user = User::factory()->create();
    $user->notify(new AccountStatusChanged(UserStatus::Blocked));

    Http::assertSent(function ($request) {
        return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/AC123/Messages.json'
            && $request['To'] === '+15551111111';
    });
});

test('an incomplete sms configuration sends nothing', function () {
    Http::fake();
    Setting::set('communications.sms_enabled', '1');
    Setting::set('communications.sms_account_sid', 'AC123');
    // auth token, from, and to are all missing.

    $user = User::factory()->create();
    $user->notify(new AccountStatusChanged(UserStatus::Blocked));

    Http::assertNothingSent();
});

test('a security notification posts to telegram once configured', function () {
    Http::fake();
    Setting::set('communications.telegram_enabled', '1');
    Setting::set('communications.telegram_bot_token', 'bot123');
    Setting::set('communications.telegram_chat_id', '-100200300');

    $user = User::factory()->create();
    $user->notify(new AccountStatusChanged(UserStatus::Suspended));

    Http::assertSent(function ($request) {
        return $request->url() === 'https://api.telegram.org/botbot123/sendMessage'
            && $request['chat_id'] === '-100200300';
    });
});

test('a notification creates a database row for a real user', function () {
    $user = User::factory()->create();

    $user->notify(new AccountStatusChanged(UserStatus::Suspended));

    expect(DatabaseNotification::where('notifiable_id', $user->id)->where('type', AccountStatusChanged::class)->exists())
        ->toBeTrue();
});

test('an anonymously-routed notification does not attempt the database channel', function () {
    // EmailAddressChanged notifies the OLD address via Notification::route(),
    // which has no notifications() relation — this must not throw.
    Notification::route('mail', 'old@example.com')
        ->notify(new EmailAddressChanged('old@example.com', 'new@example.com'));

    expect(DatabaseNotification::count())->toBe(0);
})->throwsNoExceptions();
