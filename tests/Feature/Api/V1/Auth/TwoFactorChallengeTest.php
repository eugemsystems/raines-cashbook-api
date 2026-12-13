<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

function challengeSession(User $user): array
{
    return ['login.id' => $user->id, 'login.remember' => false];
}

test('a valid recovery code completes the login and replaces the used code', function () {
    $user = User::factory()->withTwoFactor()->create();

    $response = $this->withSession(challengeSession($user))
        ->postJson('/api/v1/auth/two-factor-challenge', ['recovery_code' => 'recovery-code-1'], ['Referer' => 'http://localhost']);

    $response->assertOk();
    $response->assertJsonPath('data.id', $user->id);
    $this->assertAuthenticatedAs($user, 'web');

    expect($user->fresh()->recoveryCodes())->not->toContain('recovery-code-1');
});

test('an invalid recovery code is rejected', function () {
    $user = User::factory()->withTwoFactor()->create();

    $response = $this->withSession(challengeSession($user))
        ->postJson('/api/v1/auth/two-factor-challenge', ['recovery_code' => 'not-a-real-code'], ['Referer' => 'http://localhost']);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors('recovery_code');
    $this->assertGuest('web');
});

test('an invalid authentication code is rejected', function () {
    // withTwoFactor()'s fake secret is too short for Google2FA to accept;
    // a real TOTP secret is needed here so an invalid *code* is what's
    // actually being tested, not a malformed secret.
    $user = User::factory()->create([
        'two_factor_secret' => encrypt('ABCDEFGHIJKLMNOP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ]);

    $response = $this->withSession(challengeSession($user))
        ->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'], ['Referer' => 'http://localhost']);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors('code');
    $this->assertGuest('web');
});

test('without a challenged user in session the request fails', function () {
    $response = $this->withSession([])
        ->postJson('/api/v1/auth/two-factor-challenge', ['code' => '123456'], ['Referer' => 'http://localhost']);

    $response->assertUnprocessable();
});

test('a non-stateful request with no session fails cleanly instead of erroring', function () {
    $response = $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => '123456']);

    $response->assertUnprocessable();
});

test('two-factor challenge attempts are rate limited', function () {
    $user = User::factory()->withTwoFactor()->create();

    RateLimiter::increment(md5('two-factor'.$user->id), amount: 5);

    $response = $this->withSession(challengeSession($user))
        ->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'], ['Referer' => 'http://localhost']);

    $response->assertTooManyRequests();
});
