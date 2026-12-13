<?php

use App\Models\SocialAccount;
use App\Models\User;
use App\UserStatus;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

test('the redirect route sends the browser to the provider', function () {
    Socialite::fake('google');

    $this->get('/api/v1/auth/google/redirect')->assertRedirect();
});

test('an unsupported provider is rejected', function () {
    $this->get('/api/v1/auth/twitter/redirect')->assertNotFound();
});

test('a first-time provider login does not create an account', function () {
    Socialite::fake('github', SocialiteUser::fake([
        'id' => 'gh-123',
        'name' => 'Jason Beggs',
        'email' => 'jason@example.com',
    ]));

    $this->getJson('/api/v1/auth/github/callback')->assertUnprocessable();

    expect(User::where('email', 'jason@example.com')->exists())->toBeFalse();
    $this->assertGuest('web');
});

test('a provider login links to an existing account matched by email', function () {
    $user = User::factory()->create(['email' => 'jason@example.com']);

    Socialite::fake('github', SocialiteUser::fake([
        'id' => 'gh-123',
        'name' => 'Jason Beggs',
        'email' => 'jason@example.com',
    ]));

    $this->get('/api/v1/auth/github/callback')->assertRedirect('/dashboard');

    expect(User::count())->toBe(1);
    $this->assertAuthenticatedAs($user, 'web');
    expect($user->socialAccounts()->where('provider', 'github')->exists())->toBeTrue();
});

test('a returning linked account signs in without creating anything new', function () {
    $user = User::factory()->create(['email' => 'jason@example.com']);
    $user->socialAccounts()->create(['provider' => 'github', 'provider_user_id' => 'gh-123']);

    Socialite::fake('github', SocialiteUser::fake([
        'id' => 'gh-123',
        'name' => 'Jason Beggs',
        'email' => 'jason@example.com',
    ]));

    $this->get('/api/v1/auth/github/callback')->assertRedirect('/dashboard');

    expect(User::count())->toBe(1);
    expect(SocialAccount::count())->toBe(1);
    $this->assertAuthenticatedAs($user, 'web');
});

test('a callback returns json for a json request', function () {
    User::factory()->create(['email' => 'jason@example.com']);
    Socialite::fake('github', SocialiteUser::fake([
        'id' => 'gh-123',
        'name' => 'Jason Beggs',
        'email' => 'jason@example.com',
    ]));

    $this->getJson('/api/v1/auth/github/callback')
        ->assertOk()
        ->assertJsonPath('data.email', 'jason@example.com');
});

test('a provider account with no email is rejected', function () {
    Socialite::fake('github', SocialiteUser::fake([
        'id' => 'gh-123',
        'name' => 'Jason Beggs',
        'email' => null,
    ]));

    $this->getJson('/api/v1/auth/github/callback')->assertUnprocessable();

    $this->assertGuest('web');
});

test('a suspended account cannot sign in via a provider', function () {
    User::factory()->create(['email' => 'jason@example.com', 'status' => UserStatus::Suspended]);

    Socialite::fake('github', SocialiteUser::fake([
        'id' => 'gh-123',
        'name' => 'Jason Beggs',
        'email' => 'jason@example.com',
    ]));

    $this->getJson('/api/v1/auth/github/callback')->assertUnprocessable();

    $this->assertGuest('web');
});
