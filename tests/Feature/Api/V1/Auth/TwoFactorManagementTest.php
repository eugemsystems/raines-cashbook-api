<?php

use App\Models\User;
use Illuminate\Support\Facades\Event;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

const REFERER = ['Referer' => 'http://localhost'];

function confirmSession(): array
{
    return ['auth.password_confirmed_at' => now()->unix()];
}

test('two-factor routes require a recently confirmed password', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/auth/two-factor')->assertStatus(423);
});

test('enabling two-factor generates a secret and recovery codes', function () {
    $user = User::factory()->create();

    Event::fake([TwoFactorAuthenticationEnabled::class]);

    $this->actingAs($user)
        ->withSession(confirmSession())
        ->postJson('/api/v1/auth/two-factor', [], REFERER)
        ->assertNoContent();

    $user->refresh();
    expect($user->two_factor_secret)->not->toBeNull();
    expect($user->two_factor_recovery_codes)->not->toBeNull();
    expect($user->two_factor_confirmed_at)->toBeNull();
    Event::assertDispatched(TwoFactorAuthenticationEnabled::class);
});

test('the qr code and secret key are available once enabled', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(confirmSession())->postJson('/api/v1/auth/two-factor', [], REFERER);

    $qr = $this->actingAs($user)->withSession(confirmSession())->getJson('/api/v1/auth/two-factor/qr-code', REFERER);
    $qr->assertOk()->assertJsonStructure(['svg', 'url']);

    $secret = $this->actingAs($user)->withSession(confirmSession())->getJson('/api/v1/auth/two-factor/secret-key', REFERER);
    $secret->assertOk()->assertJsonStructure(['secretKey']);
});

test('the secret key is not available before enabling', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(confirmSession())
        ->getJson('/api/v1/auth/two-factor/secret-key', REFERER)
        ->assertNotFound();
});

test('a valid code confirms two-factor authentication', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(confirmSession())->postJson('/api/v1/auth/two-factor', [], REFERER);
    $user->refresh();

    $secretKey = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $validCode = app(Google2FA::class)->getCurrentOtp($secretKey);

    Event::fake([TwoFactorAuthenticationConfirmed::class]);

    $this->actingAs($user)
        ->withSession(confirmSession())
        ->postJson('/api/v1/auth/two-factor/confirm', ['code' => $validCode], REFERER)
        ->assertNoContent();

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();
    Event::assertDispatched(TwoFactorAuthenticationConfirmed::class);
});

test('an invalid code does not confirm two-factor authentication', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(confirmSession())->postJson('/api/v1/auth/two-factor', [], REFERER);

    $this->actingAs($user)
        ->withSession(confirmSession())
        ->postJson('/api/v1/auth/two-factor/confirm', ['code' => '000000'], REFERER)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');

    expect($user->fresh()->two_factor_confirmed_at)->toBeNull();
});

test('disabling two-factor clears the secret, recovery codes, and confirmation', function () {
    $user = User::factory()->withTwoFactor()->create();

    Event::fake([TwoFactorAuthenticationDisabled::class]);

    $this->actingAs($user)
        ->withSession(confirmSession())
        ->deleteJson('/api/v1/auth/two-factor', [], REFERER)
        ->assertNoContent();

    $user->refresh();
    expect($user->two_factor_secret)->toBeNull();
    expect($user->two_factor_recovery_codes)->toBeNull();
    expect($user->two_factor_confirmed_at)->toBeNull();
    Event::assertDispatched(TwoFactorAuthenticationDisabled::class);
});

test('recovery codes can be listed and regenerated', function () {
    $user = User::factory()->withTwoFactor()->create();

    $original = $this->actingAs($user)
        ->withSession(confirmSession())
        ->getJson('/api/v1/auth/two-factor/recovery-codes', REFERER);

    $original->assertOk();
    expect($original->json())->toHaveCount(1);

    $this->actingAs($user)
        ->withSession(confirmSession())
        ->postJson('/api/v1/auth/two-factor/recovery-codes', [], REFERER)
        ->assertNoContent();

    $regenerated = $this->actingAs($user)
        ->withSession(confirmSession())
        ->getJson('/api/v1/auth/two-factor/recovery-codes', REFERER);

    expect($regenerated->json())->not->toBe($original->json());
    expect($regenerated->json())->toHaveCount(8);
});
