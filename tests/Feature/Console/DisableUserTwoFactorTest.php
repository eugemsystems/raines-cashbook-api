<?php

use App\Models\User;

function userWithTwoFactor(): User
{
    return User::factory()->create([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code-1', 'code-2'])),
        'two_factor_confirmed_at' => now(),
    ]);
}

test('disables two-factor authentication after confirmation', function () {
    $user = userWithTwoFactor();

    $this->artisan('users:disable-two-factor', ['email' => $user->email])
        ->expectsConfirmation(
            "Disable two-factor authentication for [{$user->email}]? They'll be able to sign in with just their password until they set it up again.",
            'yes',
        )
        ->assertExitCode(0);

    $user->refresh();
    expect($user->two_factor_secret)->toBeNull();
    expect($user->two_factor_recovery_codes)->toBeNull();
    expect($user->two_factor_confirmed_at)->toBeNull();
});

test('declining the confirmation leaves two-factor untouched', function () {
    $user = userWithTwoFactor();

    $this->artisan('users:disable-two-factor', ['email' => $user->email])
        ->expectsConfirmation(
            "Disable two-factor authentication for [{$user->email}]? They'll be able to sign in with just their password until they set it up again.",
            'no',
        )
        ->assertExitCode(0);

    expect($user->fresh()->two_factor_secret)->not->toBeNull();
});

test('fails clearly for an unknown email', function () {
    $this->artisan('users:disable-two-factor', ['email' => 'nobody@example.com'])
        ->assertExitCode(1);
});

test('is a no-op for a user without two-factor enabled', function () {
    $user = User::factory()->create();

    $this->artisan('users:disable-two-factor', ['email' => $user->email])
        ->assertExitCode(0);
});
