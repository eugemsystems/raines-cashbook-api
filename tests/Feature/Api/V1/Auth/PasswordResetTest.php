<?php

use App\Models\User;
use App\Notifications\Auth\QueuedResetPassword;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
        ->assertOk();

    Notification::assertSentTo($user, QueuedResetPassword::class);
});

test('the reset link request responds identically for a registered and an unregistered email', function () {
    Notification::fake();

    $user = User::factory()->create();

    $knownResponse = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email]);
    $unknownResponse = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com']);

    $knownResponse->assertOk();
    $unknownResponse->assertOk();
    expect($unknownResponse->json('message'))->toBe($knownResponse->json('message'));

    Notification::assertSentTo($user, QueuedResetPassword::class);
    Notification::assertCount(1);
});

test('password can be reset with a valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, QueuedResetPassword::class, function (QueuedResetPassword $notification) use ($user) {
        Event::fake();
        $oldRememberToken = $user->remember_token;

        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $response->assertOk();

        $user->refresh();
        expect(Hash::check('new-password', $user->password))->toBeTrue();
        expect($user->remember_token)->not->toBe($oldRememberToken);
        Event::assertDispatched(PasswordReset::class, fn ($event) => $event->user->is($user));

        return true;
    });
});

test('password cannot be reset with an invalid token', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/v1/auth/reset-password', [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors('email');
});

test('password reset link requests are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('password-reset'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
        ->assertTooManyRequests();
});

test('password reset attempts are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('password-reset'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => 'whatever',
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertTooManyRequests();
});
