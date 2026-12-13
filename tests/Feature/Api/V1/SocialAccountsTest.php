<?php

use App\Models\User;

test('a user can list their linked accounts', function () {
    $user = User::factory()->create();
    $user->socialAccounts()->create(['provider' => 'github', 'provider_user_id' => 'gh-123']);
    $user->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'gg-456']);

    $response = $this->actingAs($user)->getJson('/api/v1/social-accounts');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);
    expect(collect($response->json('data'))->pluck('provider')->sort()->values()->all())
        ->toBe(['github', 'google']);
});

test('a linked account can be unlinked when another sign-in method remains', function () {
    $user = User::factory()->create();
    $account = $user->socialAccounts()->create(['provider' => 'github', 'provider_user_id' => 'gh-123']);

    $this->actingAs($user)
        ->deleteJson("/api/v1/social-accounts/{$account->id}")
        ->assertOk();

    expect($user->socialAccounts()->count())->toBe(0);
});

test('unlinking the last sign-in method is blocked', function () {
    $user = User::factory()->create(['password' => null]);
    $account = $user->socialAccounts()->create(['provider' => 'github', 'provider_user_id' => 'gh-123']);

    $this->actingAs($user)
        ->deleteJson("/api/v1/social-accounts/{$account->id}")
        ->assertUnprocessable();

    expect($user->socialAccounts()->count())->toBe(1);
});

test('a social-only user can unlink one provider while another remains', function () {
    $user = User::factory()->create(['password' => null]);
    $github = $user->socialAccounts()->create(['provider' => 'github', 'provider_user_id' => 'gh-123']);
    $user->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'gg-456']);

    $this->actingAs($user)
        ->deleteJson("/api/v1/social-accounts/{$github->id}")
        ->assertOk();

    expect($user->socialAccounts()->count())->toBe(1);
});

test('a user cannot unlink another users social account', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $account = $owner->socialAccounts()->create(['provider' => 'github', 'provider_user_id' => 'gh-123']);

    $this->actingAs($intruder)
        ->deleteJson("/api/v1/social-accounts/{$account->id}")
        ->assertOk();

    expect($owner->socialAccounts()->count())->toBe(1);
});
