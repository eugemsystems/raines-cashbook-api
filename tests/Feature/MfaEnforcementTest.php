<?php

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;

const MFA_ENFORCEMENT_REFERER = ['Referer' => 'http://localhost'];

function mfaEnforcementConfirmSession(): array
{
    return ['auth.password_confirmed_at' => now()->unix()];
}

test('mfa enforcement is off by default, even for a user without 2fa', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/sessions')->assertOk();
});

test('once required globally, a user without 2fa or a passkey is blocked from other endpoints', function () {
    Setting::set('security.require_2fa_globally', '1');
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/sessions')->assertForbidden();
});

test('a user with confirmed two-factor is not blocked', function () {
    Setting::set('security.require_2fa_globally', '1');
    $user = User::factory()->create([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_confirmed_at' => now(),
    ]);

    $this->actingAs($user)->getJson('/api/v1/sessions')->assertOk();
});

test('a user with a passkey is not blocked, even without totp', function () {
    Setting::set('security.require_2fa_globally', '1');
    $user = User::factory()->create();
    $user->passkeys()->create([
        'name' => 'YubiKey',
        'credential_id' => 'cred-id',
        'credential' => ['type' => 'public-key'],
    ]);

    $this->actingAs($user)->getJson('/api/v1/sessions')->assertOk();
});

test('a non-compliant user can still reach the routes needed to become compliant or sign out', function () {
    Setting::set('security.require_2fa_globally', '1');
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/user')->assertOk();
    $this->actingAs($user)->postJson('/api/v1/auth/logout', [], MFA_ENFORCEMENT_REFERER)->assertOk();
    $this->actingAs($user)->getJson('/api/v1/auth/confirmed-password-status')->assertOk();
    $this->actingAs($user)
        ->withSession(mfaEnforcementConfirmSession())
        ->getJson('/api/v1/auth/two-factor/qr-code', MFA_ENFORCEMENT_REFERER)
        ->assertOk();
});

test('enforcement can be scoped to specific roles instead of everyone', function () {
    Role::findOrCreate('finance');
    Setting::set('security.require_2fa_for_roles', 'finance');

    $financeUser = User::factory()->create();
    $financeUser->assignRole('finance');
    $regularUser = User::factory()->create();

    $this->actingAs($financeUser)->getJson('/api/v1/sessions')->assertForbidden();
    $this->actingAs($regularUser)->getJson('/api/v1/sessions')->assertOk();
});
