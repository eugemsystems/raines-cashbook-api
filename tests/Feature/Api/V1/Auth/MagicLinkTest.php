<?php

use App\Models\User;
use App\Notifications\MagicLinkNotification;
use App\UserStatus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

function magicLinkUrlFor(User $user): string
{
    $url = null;

    Notification::assertSentTo($user, MagicLinkNotification::class, function (MagicLinkNotification $notification) use ($user, &$url) {
        $url = $notification->toMail($user)->actionUrl;

        return true;
    });

    return $url;
}

test('a magic link is sent for an existing account', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/magic-link', ['email' => $user->email])
        ->assertOk();

    Notification::assertSentTo($user, MagicLinkNotification::class);
});

test('the response is identical for a registered and an unregistered email', function () {
    Notification::fake();

    $user = User::factory()->create();

    $knownResponse = $this->postJson('/api/v1/auth/magic-link', ['email' => $user->email]);
    $unknownResponse = $this->postJson('/api/v1/auth/magic-link', ['email' => 'nobody@example.com']);

    $knownResponse->assertOk();
    $unknownResponse->assertOk();
    expect($unknownResponse->json('message'))->toBe($knownResponse->json('message'));

    Notification::assertSentTo($user, MagicLinkNotification::class);
    Notification::assertCount(1);
});

test('a valid magic link logs the user in and redirects', function () {
    Notification::fake();

    $user = User::factory()->create();
    $this->postJson('/api/v1/auth/magic-link', ['email' => $user->email]);

    $response = $this->get(magicLinkUrlFor($user));

    $response->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user, 'web');
});

test('a valid magic link returns json for a json request', function () {
    Notification::fake();

    $user = User::factory()->create();
    $this->postJson('/api/v1/auth/magic-link', ['email' => $user->email]);

    $this->getJson(magicLinkUrlFor($user))
        ->assertOk()
        ->assertJsonPath('data.email', $user->email);
});

test('a magic link can only be used once', function () {
    Notification::fake();

    $user = User::factory()->create();
    $this->postJson('/api/v1/auth/magic-link', ['email' => $user->email]);
    $url = magicLinkUrlFor($user);

    $this->get($url)->assertRedirect('/dashboard');

    // The link itself is spent now — a second click must fail even though
    // the first login is still active.
    $this->getJson($url)->assertUnprocessable();
});

test('an expired magic link is rejected', function () {
    Notification::fake();

    $user = User::factory()->create();
    $this->postJson('/api/v1/auth/magic-link', ['email' => $user->email]);
    $url = magicLinkUrlFor($user);

    $this->travel(16)->minutes();

    $this->getJson($url)->assertUnprocessable();
    $this->assertGuest('web');
});

test('a suspended account cannot use a magic link', function () {
    Notification::fake();

    $user = User::factory()->create(['status' => UserStatus::Suspended]);
    $this->postJson('/api/v1/auth/magic-link', ['email' => $user->email]);

    $this->getJson(magicLinkUrlFor($user))->assertUnprocessable();
    $this->assertGuest('web');
});

test('magic link requests are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('magic-link'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $this->postJson('/api/v1/auth/magic-link', ['email' => $user->email])
        ->assertTooManyRequests();
});
