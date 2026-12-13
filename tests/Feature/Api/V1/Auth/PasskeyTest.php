<?php

use App\Models\User;
use Laravel\Passkeys\Passkey;

const PASSKEY_REFERER = ['Referer' => 'http://localhost'];

function passwordConfirmedSession(): array
{
    return ['auth.password_confirmed_at' => now()->unix()];
}

test('login options are generated and stashed in the session', function () {
    $response = $this->getJson('/api/v1/auth/passkeys/login/options', PASSKEY_REFERER);

    $response->assertOk();
    $response->assertJsonStructure(['options']);
    expect(session()->has('passkey.verification_options'))->toBeTrue();
});

test('login options require a browser session', function () {
    $this->getJson('/api/v1/auth/passkeys/login/options')
        ->assertStatus(501);
});

test('logging in with a malformed credential is rejected', function () {
    $this->withSession(['passkey.verification_options' => 'irrelevant'])
        ->postJson('/api/v1/auth/passkeys/login', [
            'credential' => ['id' => 'x', 'rawId' => 'x', 'type' => 'public-key', 'response' => []],
        ], PASSKEY_REFERER)
        ->assertUnprocessable();

    $this->assertGuest('web');
});

test('registration options require authentication', function () {
    $this->getJson('/api/v1/auth/passkeys/options', PASSKEY_REFERER)
        ->assertUnauthorized();
});

test('registration options require a recently confirmed password', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/auth/passkeys/options', PASSKEY_REFERER)
        ->assertStatus(423);
});

test('registration options are generated once the password is confirmed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(passwordConfirmedSession())
        ->getJson('/api/v1/auth/passkeys/options', PASSKEY_REFERER)
        ->assertOk()
        ->assertJsonStructure(['options']);

    expect(session()->has('passkey.registration_options'))->toBeTrue();
});

test('registering with a malformed credential is rejected', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(passwordConfirmedSession())
        ->postJson('/api/v1/auth/passkeys', [
            'name' => 'My device',
            'credential' => ['id' => 'x', 'rawId' => 'x', 'type' => 'public-key', 'response' => []],
        ], PASSKEY_REFERER)
        ->assertUnprocessable();
});

test('confirmation options do not require a prior password confirmation', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/auth/passkeys/confirm/options', PASSKEY_REFERER)
        ->assertOk()
        ->assertJsonStructure(['options']);
});

test('a user cannot delete another users passkey', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $passkey = Passkey::forceCreate([
        'user_id' => $owner->id,
        'name' => "Owner's device",
        'credential_id' => 'cred-1',
        'credential' => ['type' => 'public-key'],
    ]);

    $this->actingAs($intruder)
        ->withSession(passwordConfirmedSession())
        ->deleteJson("/api/v1/auth/passkeys/{$passkey->id}", [], PASSKEY_REFERER)
        ->assertForbidden();

    expect(Passkey::find($passkey->id))->not->toBeNull();
});

test('a user can delete their own passkey', function () {
    $user = User::factory()->create();

    $passkey = Passkey::forceCreate([
        'user_id' => $user->id,
        'name' => 'My device',
        'credential_id' => 'cred-2',
        'credential' => ['type' => 'public-key'],
    ]);

    $this->actingAs($user)
        ->withSession(passwordConfirmedSession())
        ->deleteJson("/api/v1/auth/passkeys/{$passkey->id}", [], PASSKEY_REFERER)
        ->assertOk()
        ->assertExactJson(['status' => 'passkey-deleted']);

    expect(Passkey::find($passkey->id))->toBeNull();
});

test('deleting a passkey requires a recently confirmed password', function () {
    $user = User::factory()->create();

    $passkey = Passkey::forceCreate([
        'user_id' => $user->id,
        'name' => 'My device',
        'credential_id' => 'cred-3',
        'credential' => ['type' => 'public-key'],
    ]);

    $this->actingAs($user)
        ->deleteJson("/api/v1/auth/passkeys/{$passkey->id}")
        ->assertStatus(423);

    expect(Passkey::find($passkey->id))->not->toBeNull();
});
