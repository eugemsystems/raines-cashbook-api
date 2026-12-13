<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    Role::findOrCreate('super-admin');
});

test('a super-admin can list every system permission, grouped by module', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/permissions');

    $response->assertOk();
    expect($response->json('data.Users'))->toHaveKey('core.users.view');
    expect($response->json('data.Users'))->toHaveKey('core.users.create');
    expect($response->json('data'))->toHaveKey('Roles & Permissions');
});

test('a super-admin can list roles with their permissions and user counts', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/roles');

    $response->assertOk();
    $superAdminRow = collect($response->json('data'))->firstWhere('name', 'super-admin');
    expect($superAdminRow['users_count'])->toBe(1);
    expect($superAdminRow['is_protected'])->toBeTrue();
});

test('a super-admin can create a role with an initial set of permissions', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $response = $this->actingAs($admin)->postJson('/api/v1/admin/roles', [
        'name' => 'billing-clerk',
        'permissions' => ['core.users.view'],
    ]);

    $response->assertCreated();
    // Explicit guard — this runs after an authenticated request, and
    // auth:sanctum rewrites config('auth.defaults.guard') to 'sanctum' for
    // the rest of it (Laravel's Auth::shouldUse()), which would otherwise
    // make this static lookup miss the 'web'-guarded role entirely.
    expect(Role::findByName('billing-clerk', 'web')->hasPermissionTo('core.users.view'))->toBeTrue();
    expect(AuditLog::where('event', 'admin.role.created')->exists())->toBeTrue();
});

test('creating a role named after a protected role is rejected', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/roles', ['name' => 'super-admin'])
        ->assertUnprocessable();
});

test('a super-admin can update a role\'s permissions', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $role = Role::create(['name' => 'billing-clerk']);

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/roles/{$role->id}/permissions", ['permissions' => ['core.users.view', 'core.audit.view']])
        ->assertOk();

    expect($role->fresh()->permissions->pluck('name')->all())
        ->toEqualCanonicalizing(['core.users.view', 'core.audit.view']);
    expect(AuditLog::where('event', 'admin.role.permissions_updated')->exists())->toBeTrue();
});

test('a super-admin can delete a custom role', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $role = Role::create(['name' => 'billing-clerk']);

    $this->actingAs($admin)->deleteJson("/api/v1/admin/roles/{$role->id}")->assertNoContent();

    expect(Role::find($role->id))->toBeNull();
    expect(AuditLog::where('event', 'admin.role.deleted')->exists())->toBeTrue();
});

test('deleting a protected role is rejected', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $protected = Role::findByName('super-admin', 'web');

    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/roles/{$protected->id}")
        ->assertUnprocessable();

    expect($protected->fresh())->not->toBeNull();
});

test('granting a permission directly to a user actually grants functional access', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $plainUser = User::factory()->create();

    // Before: no role, no permission — can't list users.
    $this->actingAs($plainUser)->getJson('/api/v1/admin/users')->assertForbidden();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/users/{$plainUser->id}/permissions", ['permissions' => ['core.users.view']])
        ->assertOk();

    // After: the direct grant alone is enough, with no role assigned at all.
    // A fresh instance, not the same $plainUser object used in the "before"
    // check above — that object's `permissions` relation was memoized as
    // empty by hasDirectPermission()'s loadMissing() call during the 403
    // check, and actingAs() doesn't force a requery of a reused object
    // (a real request always resolves the user fresh from the guard, so
    // this staleness is purely a test artifact, not an app bug).
    $this->actingAs($plainUser->fresh())->getJson('/api/v1/admin/users')->assertOk();
    expect(AuditLog::where('event', 'admin.user.permissions_updated')->exists())->toBeTrue();
});

test('a user granted only core.roles.manage can manage roles and permissions without being an admin', function () {
    $delegate = User::factory()->create();
    $delegate->givePermissionTo('core.roles.manage');

    $this->actingAs($delegate)->getJson('/api/v1/admin/permissions')->assertOk();
    $this->actingAs($delegate)->postJson('/api/v1/admin/roles', ['name' => 'new-role'])->assertCreated();
});

test('a regular user without core.roles.manage cannot access any of these endpoints', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/admin/permissions')->assertForbidden();
    $this->actingAs($user)->getJson('/api/v1/admin/roles')->assertForbidden();
    $this->actingAs($user)->postJson('/api/v1/admin/roles', ['name' => 'x'])->assertForbidden();
});
