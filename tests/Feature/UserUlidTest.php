<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;

test('every new user gets a unique lowercase 26-character ulid', function () {
    $users = User::factory()->count(3)->create();

    expect($users->pluck('ulid')->unique())->toHaveCount(3);

    foreach ($users as $user) {
        expect($user->ulid)->toMatch('/^[0-9a-hjkmnp-tv-z]{26}$/');
    }
});

test('the bigint id remains the primary and route key', function () {
    $user = User::factory()->create();

    expect($user->getKeyName())->toBe('id')
        ->and($user->getRouteKeyName())->toBe('id')
        ->and($user->getKey())->toBeInt();
});

test('the ulid is exposed on the current-user and admin user resources', function () {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $other = User::factory()->create();

    $this->actingAs($admin)->getJson('/api/v1/user')
        ->assertOk()
        ->assertJsonPath('data.ulid', $admin->ulid);

    $rows = collect($this->actingAs($admin)->getJson('/api/v1/admin/users')->assertOk()->json('data'));

    expect($rows->firstWhere('id', $other->id)['ulid'])->toBe($other->ulid);
});

test('the ulid cannot be mass-assigned', function () {
    $user = User::factory()->create();
    $original = $user->ulid;

    $user->fill(['ulid' => '01hzzzzzzzzzzzzzzzzzzzzzzz'])->save();

    expect($user->fresh()->ulid)->toBe($original);
});
