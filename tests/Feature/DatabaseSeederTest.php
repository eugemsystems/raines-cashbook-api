<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PermissionSeeder;
use Spatie\Permission\Models\Permission;

// DatabaseSeeder runs under WithoutModelEvents (as `migrate:fresh --seed` does),
// so nothing here may depend on Eloquent events firing.

test('the database seeder runs from a fresh database', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', 'admin@eugemai.com')->firstOrFail();

    expect($admin->ulid)->toMatch('/^[0-9a-hjkmnp-tv-z]{26}$/')
        ->and($admin->hasRole('super-admin'))->toBeTrue()
        ->and(Permission::count())->toBe(83);
});

test('the seeders can be run repeatedly without duplicating permissions', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(PermissionSeeder::class);

    expect(Permission::count())->toBe(83);
});

test('a user created with model events disabled still gets a ulid', function () {
    $user = User::withoutEvents(fn () => User::factory()->create());

    expect($user->fresh()->ulid)->toMatch('/^[0-9a-hjkmnp-tv-z]{26}$/');
});
