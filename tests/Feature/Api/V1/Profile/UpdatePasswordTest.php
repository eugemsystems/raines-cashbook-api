<?php

use App\Models\User;
use App\Notifications\Security\PasswordChanged;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

test('a user can change their own password over a session', function () {
    Notification::fake();
    $user = User::factory()->create(['password' => 'old-password']);

    $this->actingAs($user)->putJson('/api/v1/profile/password', [
        'current_password' => 'old-password',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertNoContent();

    expect(Hash::check('new-password-123', $user->fresh()->password))->toBeTrue();
    Notification::assertSentTo($user, PasswordChanged::class);
});

test('a user can change their own password over a bearer token', function () {
    Notification::fake();
    $user = User::factory()->create(['password' => 'old-password']);
    $token = $user->createToken('device')->plainTextToken;

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->putJson('/api/v1/profile/password', [
            'current_password' => 'old-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertNoContent();

    expect(Hash::check('new-password-123', $user->fresh()->password))->toBeTrue();
});

test('changing the password requires the correct current password', function () {
    $user = User::factory()->create(['password' => 'old-password']);

    $this->actingAs($user)->putJson('/api/v1/profile/password', [
        'current_password' => 'wrong-password',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertUnprocessable();

    expect(Hash::check('old-password', $user->fresh()->password))->toBeTrue();
});

test('a guest cannot change a password', function () {
    $this->putJson('/api/v1/profile/password', [
        'current_password' => 'x',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertUnauthorized();
});
