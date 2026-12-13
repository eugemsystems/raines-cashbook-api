<?php

use App\Models\Role;
use App\Models\User;
use App\UserStatus;

test('creates a new user and assigns the super-admin role', function () {
    $this->artisan('make:super-admin')
        ->expectsQuestion('Email address', 'admin@example.com')
        ->expectsQuestion('Name', 'Admin')
        ->expectsQuestion('Password', 'correct-horse-battery-staple')
        ->assertExitCode(0);

    $user = User::firstWhere('email', 'admin@example.com');

    expect($user)->not->toBeNull();
    expect($user->hasRole('super-admin'))->toBeTrue();
    expect($user->status)->toBe(UserStatus::Active);
    expect($user->email_verified_at)->not->toBeNull();
});

test('promotes an existing user to super-admin', function () {
    $user = User::factory()->create(['status' => UserStatus::PendingVerification]);

    $this->artisan('make:super-admin')
        ->expectsQuestion('Email address', $user->email)
        ->expectsConfirmation("A user with email [{$user->email}] already exists. Promote them to super-admin?", 'yes')
        ->assertExitCode(0);

    expect($user->fresh()->hasRole('super-admin'))->toBeTrue();
    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('declining to promote an existing user aborts without changes', function () {
    $user = User::factory()->create(['status' => UserStatus::PendingVerification]);

    $this->artisan('make:super-admin')
        ->expectsQuestion('Email address', $user->email)
        ->expectsConfirmation("A user with email [{$user->email}] already exists. Promote them to super-admin?", 'no')
        ->assertExitCode(0);

    expect($user->fresh()->hasRole('super-admin'))->toBeFalse();
    expect($user->fresh()->status)->toBe(UserStatus::PendingVerification);
});

test('confirms before creating another super-admin when one already exists', function () {
    $existing = User::factory()->create();
    $existing->assignRole(Role::findOrCreate('super-admin'));

    $this->artisan('make:super-admin')
        ->expectsConfirmation('Create another super-admin anyway?', 'no')
        ->assertExitCode(0);

    expect(User::role('super-admin')->count())->toBe(1);
});
