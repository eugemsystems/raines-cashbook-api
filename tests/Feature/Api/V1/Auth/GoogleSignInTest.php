<?php

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function gsClaims(array $over = []): array
{
    return array_merge([
        'aud' => 'client-123.apps.googleusercontent.com', 'iss' => 'https://accounts.google.com', 'sub' => 'g-1001', 'email' => 'chipo@example.com',
        'email_verified' => 'true', 'name' => 'Chipo Moyo', 'exp' => (string) (time() + 3000),
    ], $over);
}

function gsSignIn(array $claims, int $status = 200)
{
    config(['services.google.client_id' => 'client-123.apps.googleusercontent.com']);
    Http::fake(['oauth2.googleapis.com/*' => Http::response($claims, $status)]);

    return test()->postJson('/api/v1/auth/google', ['credential' => 'a-google-id-token']);
}

it('tells the sign-in page which Google app to use', function () {
    config(['services.google.client_id' => 'client-123.apps.googleusercontent.com']);
    $this->getJson('/api/v1/auth/google/config')->assertOk()->assertJsonPath('data.client_id', 'client-123.apps.googleusercontent.com');
});

it('does not create an account for someone new to Cashbook', function () {
    gsSignIn(gsClaims())->assertUnprocessable();

    expect(User::firstWhere('email', 'chipo@example.com'))->toBeNull();
});

it('signs in the existing account that has the same email, without making a second one', function () {
    $existing = User::factory()->create(['email' => 'chipo@example.com']);

    gsSignIn(gsClaims())->assertOk()->assertJsonPath('data.email', 'chipo@example.com');

    expect(User::query()->where('email', 'chipo@example.com')->count())->toBe(1)
        ->and(SocialAccount::query()->where('user_id', $existing->id)->exists())->toBeTrue();
});

it('refuses a token made for another app, an unverified email, an expired token or one Google rejects', function () {
    gsSignIn(gsClaims(['aud' => 'someone-elses-app']))->assertUnprocessable();
    gsSignIn(gsClaims(['email_verified' => 'false']))->assertUnprocessable();
    gsSignIn(gsClaims(['exp' => (string) (time() - 10)]))->assertUnprocessable();
    gsSignIn(['error' => 'invalid_token'], 400)->assertUnprocessable();

    expect(User::query()->where('email', 'chipo@example.com')->exists())->toBeFalse();
});

it('is switched off until a Google client id is set', function () {
    config(['services.google.client_id' => null]);
    $this->postJson('/api/v1/auth/google', ['credential' => 'x'])->assertUnprocessable();
});

it('does not let Google skip two-step verification', function () {
    User::factory()->create(['email' => 'chipo@example.com', 'two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()]);

    gsSignIn(gsClaims())->assertUnprocessable()->assertJsonValidationErrors('credential');
});
