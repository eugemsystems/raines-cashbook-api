<?php

use App\Models\User;
use App\UserStatus;
use Illuminate\Support\Facades\RateLimiter;

test('a stateful request authenticates via session and receives no token', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ], ['Referer' => 'http://localhost']);

    $response->assertOk();
    $response->assertJsonPath('data.id', $user->id);
    $response->assertJsonMissingPath('token');
    $this->assertAuthenticatedAs($user, 'web');
});

test('a non-frontend request authenticates via a bearer token', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertOk();
    $response->assertJsonPath('data.id', $user->id);
    $response->assertJsonStructure(['token']);
    $this->assertGuest('web');
});

test('invalid password is rejected with a generic message', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors('email');
    $this->assertGuest('web');
});

test('unknown email is rejected with the same generic message as a wrong password', function () {
    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'whatever',
    ]);

    $response->assertUnprocessable();

    $unknownEmailMessage = $response->json('errors.email.0');

    $user = User::factory()->create();
    $wrongPasswordResponse = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    expect($wrongPasswordResponse->json('errors.email.0'))->toBe($unknownEmailMessage);
});

test('suspended accounts cannot log in', function () {
    $user = User::factory()->create(['status' => UserStatus::Suspended]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors('email');
    $this->assertGuest('web');
});

test('two-factor enabled accounts get a challenge response instead of being logged in', function () {
    $user = User::factory()->withTwoFactor()->create();

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ], ['Referer' => 'http://localhost']);

    $response->assertOk();
    $response->assertExactJson(['two_factor' => true]);
    $this->assertGuest('web');
    $this->assertTrue(session()->has('login.id'));
});

test('the two-factor challenge session handoff lets the existing two-factor login route complete authentication', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->withSession([])->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ], ['Referer' => 'http://localhost'])->assertExactJson(['two_factor' => true]);

    $this->assertEquals($user->id, session('login.id'));
});

test('login attempts are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('login is rejected when reCAPTCHA is configured and no token is sent', function () {
    config(['services.recaptcha.secret_key' => 'test-secret']);
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertUnprocessable();

    $this->assertGuest();
});

test('login succeeds without a reCAPTCHA token when it is not configured', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ], ['Referer' => 'http://localhost'])->assertOk();
});
