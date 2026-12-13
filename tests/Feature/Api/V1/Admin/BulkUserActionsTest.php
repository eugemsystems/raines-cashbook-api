<?php

use App\Models\User;
use App\UserStatus;
use Database\Seeders\RoleSeeder;

// Named distinctly from other admin test files' identical helpers — Pest
// test files share one global function/const namespace, so identically
// named top-level declarations collide across files.
const BULK_TEST_REFERER = ['Referer' => 'http://localhost'];

function bulkTestConfirmSession(): array
{
    return ['auth.password_confirmed_at' => now()->unix()];
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('a super-admin can bulk suspend users, skipping their own account', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $targets = User::factory()->count(2)->create(['status' => UserStatus::Active]);

    $response = $this->actingAs($admin)->postJson('/api/v1/admin/users/bulk-suspend', [
        'user_ids' => [...$targets->pluck('id'), $admin->id],
    ]);

    $response->assertOk();
    expect($response->json('data.succeeded'))->toEqualCanonicalizing($targets->pluck('id')->all());
    expect($response->json('data.failed.0.id'))->toBe($admin->id);

    foreach ($targets as $target) {
        expect($target->fresh()->status)->toBe(UserStatus::Suspended);
    }
    expect($admin->fresh()->status)->not->toBe(UserStatus::Suspended);
});

test('a super-admin can bulk reactivate users', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $targets = User::factory()->count(2)->create(['status' => UserStatus::Suspended]);

    $response = $this->actingAs($admin)->postJson('/api/v1/admin/users/bulk-reactivate', [
        'user_ids' => $targets->pluck('id')->all(),
    ]);

    $response->assertOk();
    expect($response->json('data.succeeded'))->toEqualCanonicalizing($targets->pluck('id')->all());

    foreach ($targets as $target) {
        expect($target->fresh()->status)->toBe(UserStatus::Active);
    }
});

test('a super-admin can bulk delete users, which deactivates them', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $targets = User::factory()->count(2)->create(['status' => UserStatus::Active]);

    $response = $this->actingAs($admin)
        ->withSession(bulkTestConfirmSession())
        ->postJson('/api/v1/admin/users/bulk-delete', [
            'user_ids' => $targets->pluck('id')->all(),
        ], BULK_TEST_REFERER);

    $response->assertOk();
    expect($response->json('data.succeeded'))->toEqualCanonicalizing($targets->pluck('id')->all());

    foreach ($targets as $target) {
        expect($target->fresh()->status)->toBe(UserStatus::Deactivated);
    }
});

test('bulk delete rejects deleting the only super-admin even alongside other users', function () {
    $levelOneAdmin = User::factory()->create();
    $levelOneAdmin->assignRole('level1');
    $onlySuperAdmin = User::factory()->create();
    $onlySuperAdmin->assignRole('super-admin');
    $regular = User::factory()->create(['status' => UserStatus::Active]);

    $response = $this->actingAs($levelOneAdmin)
        ->withSession(bulkTestConfirmSession())
        ->postJson('/api/v1/admin/users/bulk-delete', [
            'user_ids' => [$onlySuperAdmin->id, $regular->id],
        ], BULK_TEST_REFERER);

    $response->assertOk();
    expect($response->json('data.succeeded'))->toBe([$regular->id]);
    expect($response->json('data.failed.0.id'))->toBe($onlySuperAdmin->id);
    expect($onlySuperAdmin->fresh()->status)->not->toBe(UserStatus::Deactivated);
    expect($regular->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('bulk delete without a recently confirmed password is rejected', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/users/bulk-delete', ['user_ids' => [$target->id]])
        ->assertStatus(423);

    expect($target->fresh()->status)->not->toBe(UserStatus::Deactivated);
});

test('a regular user cannot bulk suspend users', function () {
    $user = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/admin/users/bulk-suspend', ['user_ids' => [$target->id]])
        ->assertForbidden();
});

test('bulk actions validate the user_ids payload', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/users/bulk-suspend', ['user_ids' => []])
        ->assertUnprocessable();

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/users/bulk-suspend', ['user_ids' => [999999]])
        ->assertUnprocessable();
});
