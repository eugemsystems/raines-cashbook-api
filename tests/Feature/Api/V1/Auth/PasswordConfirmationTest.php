<?php

use App\Models\User;

test('password can be confirmed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/auth/confirm-password', ['password' => 'password'], ['Referer' => 'http://localhost'])
        ->assertCreated()
        ->assertJson(['confirmed' => true]);

    expect(session('auth.password_confirmed_at'))->not->toBeNull();
});

test('confirming a password redirects to the originally requested page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['url.intended' => 'http://localhost/admin/users'])
        ->postJson('/api/v1/auth/confirm-password', ['password' => 'password'], ['Referer' => 'http://localhost'])
        ->assertCreated()
        ->assertJson(['confirmed' => true, 'redirect' => 'http://localhost/admin/users']);
});

test('an incorrect password is not confirmed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/auth/confirm-password', ['password' => 'wrong-password'], ['Referer' => 'http://localhost'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect(session('auth.password_confirmed_at'))->toBeNull();
});

test('the confirmation status reflects a recent confirmation', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/auth/confirm-password', ['password' => 'password'], ['Referer' => 'http://localhost'])
        ->assertCreated();

    $this->getJson('/api/v1/auth/confirmed-password-status', ['Referer' => 'http://localhost'])
        ->assertOk()
        ->assertExactJson(['confirmed' => true]);
});

test('the confirmation status reflects an unconfirmed state', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/auth/confirmed-password-status', ['Referer' => 'http://localhost'])
        ->assertOk()
        ->assertExactJson(['confirmed' => false]);
});

test('confirming via the new endpoint satisfies the settings/security page RequirePassword gate', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('security.edit'))->assertRedirect(route('password.confirm'));

    $this->actingAs($user)
        ->postJson('/api/v1/auth/confirm-password', ['password' => 'password'], ['Referer' => 'http://localhost'])
        ->assertCreated();

    $this->actingAs($user)->get(route('security.edit'))->assertOk();
});
