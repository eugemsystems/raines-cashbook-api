<?php

use App\Models\AuditLog;
use App\Models\ElevatedRole;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->viewer = Role::create(['name' => 'user-viewer', 'guard_name' => 'web']);
    $this->viewer->givePermissionTo('core.users.view');
});

test('an admin can grant a user temporary elevated access', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $response = $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/elevate", [
        'role' => 'user-viewer',
        'reason' => 'Investigating an incident',
        'minutes' => 30,
    ]);

    $response->assertCreated();
    expect($response->json('data.is_active'))->toBeTrue();

    // The target had no admin role at all, yet the elevation alone now
    // lets them through a route gated by the full-admin `manage-users` ability.
    $this->actingAs($target)->getJson('/api/v1/admin/users')->assertOk();

    $entry = AuditLog::where('event', 'admin.elevation.granted')->first();
    expect($entry)->not->toBeNull();
    expect($entry->causer_id)->toBe($admin->id);
    expect($entry->subject_id)->toBe($target->id);
});

test('elevation expires on its own once the window passes, with no manual step required', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/elevate", [
        'role' => 'user-viewer',
        'reason' => 'Investigating an incident',
        'minutes' => 30,
    ])->assertCreated();

    $this->actingAs($target)->getJson('/api/v1/admin/users')->assertOk();

    $this->travel(31)->minutes();

    $this->actingAs($target)->getJson('/api/v1/admin/users')->assertForbidden();
});

test('an admin can revoke an elevation early', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $grant = $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/elevate", [
        'role' => 'user-viewer',
        'reason' => 'Investigating an incident',
        'minutes' => 30,
    ])->json('data');

    $this->actingAs($admin)->postJson("/api/v1/admin/elevations/{$grant['id']}/revoke")->assertNoContent();

    $this->actingAs($target)->getJson('/api/v1/admin/users')->assertForbidden();

    expect(AuditLog::where('event', 'admin.elevation.revoked')->exists())->toBeTrue();
});

test('revoking an already-ended elevation is rejected', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $grant = $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/elevate", [
        'role' => 'user-viewer',
        'reason' => 'Investigating an incident',
        'minutes' => 30,
    ])->json('data');

    $this->actingAs($admin)->postJson("/api/v1/admin/elevations/{$grant['id']}/revoke")->assertNoContent();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/elevations/{$grant['id']}/revoke")
        ->assertUnprocessable();
});

test('a user who already has super-admin cannot be granted elevation', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $alreadyAdmin = User::factory()->create();
    $alreadyAdmin->assignRole('super-admin');

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$alreadyAdmin->id}/elevate", [
            'role' => 'user-viewer',
            'reason' => 'Pointless',
            'minutes' => 30,
        ])
        ->assertUnprocessable();
});

test('a user cannot be granted a second active elevation', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/elevate", [
        'role' => 'user-viewer',
        'reason' => 'First',
        'minutes' => 30,
    ])->assertCreated();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$target->id}/elevate", [
            'role' => 'user-viewer',
            'reason' => 'Second',
            'minutes' => 30,
        ])
        ->assertUnprocessable();
});

test('a non-admin cannot grant or revoke elevation', function () {
    $user = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($user)
        ->postJson("/api/v1/admin/users/{$target->id}/elevate", ['role' => 'user-viewer', 'reason' => 'x', 'minutes' => 30])
        ->assertForbidden();
});

test('elevation requests validate the duration and reason', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$target->id}/elevate", ['role' => 'user-viewer', 'reason' => '', 'minutes' => 30])
        ->assertUnprocessable();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$target->id}/elevate", ['role' => 'user-viewer', 'reason' => 'x', 'minutes' => 0])
        ->assertUnprocessable();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$target->id}/elevate", ['role' => 'user-viewer', 'reason' => 'x', 'minutes' => 100000])
        ->assertUnprocessable();
});

test('the scheduled command closes out due elevations and leaves active ones alone', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $due = User::factory()->create();
    $stillActive = User::factory()->create();

    ElevatedRole::create([
        'user_id' => $due->id,
        'granted_by_id' => $admin->id,
        'reason' => 'x',
        'expires_at' => now()->subMinute(),
    ]);
    $activeGrant = ElevatedRole::create([
        'user_id' => $stillActive->id,
        'granted_by_id' => $admin->id,
        'reason' => 'x',
        'expires_at' => now()->addMinutes(30),
    ]);

    Artisan::call('elevations:expire');

    expect(ElevatedRole::where('user_id', $due->id)->first()->ended_at)->not->toBeNull();
    expect($activeGrant->fresh()->ended_at)->toBeNull();
    expect(AuditLog::where('event', 'system.elevation.expired')->count())->toBe(1);
});

test('a super-admin can list elevations', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/elevate", [
        'role' => 'user-viewer',
        'reason' => 'Investigating',
        'minutes' => 30,
    ])->assertCreated();

    $response = $this->actingAs($admin)->getJson('/api/v1/admin/elevations');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

test('an elevation lends only the chosen roles permissions, not everything', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/elevate", [
        'role' => 'user-viewer',
        'reason' => 'Covering the help desk',
        'minutes' => 30,
    ])->assertCreated()->assertJsonPath('data.role', 'user-viewer');

    $this->actingAs($target)->getJson('/api/v1/admin/users')->assertOk();
    $this->actingAs($target)->getJson('/api/v1/admin/roles')->assertForbidden();
    $this->actingAs($target)->getJson('/api/v1/admin/elevations')->assertForbidden();
});

test('super-admin cannot be lent through an elevation', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$target->id}/elevate", ['role' => 'super-admin', 'reason' => 'x', 'minutes' => 30])
        ->assertUnprocessable();
});

test('a role is required and must exist', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$target->id}/elevate", ['reason' => 'x', 'minutes' => 30])
        ->assertUnprocessable();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$target->id}/elevate", ['role' => 'nope', 'reason' => 'x', 'minutes' => 30])
        ->assertUnprocessable();
});

test('nobody can lend a role holding permissions they lack themselves', function () {
    $grantor = User::factory()->create();
    $grantorRole = Role::create(['name' => 'elevator', 'guard_name' => 'web']);
    $grantorRole->givePermissionTo('core.users.elevate');
    $grantor->assignRole($grantorRole);
    $target = User::factory()->create();

    $this->actingAs($grantor)
        ->postJson("/api/v1/admin/users/{$target->id}/elevate", ['role' => 'user-viewer', 'reason' => 'x', 'minutes' => 30])
        ->assertUnprocessable();
});

test('an elevation never lends role or permission management, so the user cannot escalate', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $target = User::factory()->create();
    $lent = Role::create(['name' => 'power-role', 'guard_name' => 'web']);
    $lent->givePermissionTo(['core.users.view', 'core.users.manage_roles', 'core.roles.manage', 'core.users.elevate']);

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/elevate", [
        'role' => 'power-role',
        'reason' => 'x',
        'minutes' => 30,
    ])->assertCreated();

    $this->actingAs($target)->getJson('/api/v1/admin/users')->assertOk();
    $this->actingAs($target)->patchJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['super-admin']])->assertForbidden();
    $this->actingAs($target)->patchJson("/api/v1/admin/users/{$target->id}/permissions", ['permissions' => ['core.roles.manage']])->assertForbidden();
    expect($target->fresh()->hasRole('super-admin'))->toBeFalse();
});

test('nobody can grant roles or permissions beyond what they natively hold', function () {
    $strong = Role::create(['name' => 'strong', 'guard_name' => 'web']);
    $strong->givePermissionTo(['core.users.view', 'core.audit.view']);
    $manager = Role::create(['name' => 'manager', 'guard_name' => 'web']);
    $manager->givePermissionTo(['core.users.view', 'core.users.manage_roles', 'core.roles.manage']);
    $actor = User::factory()->create();
    $actor->assignRole($manager);
    $target = User::factory()->create();

    $this->actingAs($actor)->patchJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['strong']])->assertUnprocessable();
    $this->actingAs($actor)->patchJson("/api/v1/admin/users/{$target->id}/permissions", ['permissions' => ['core.audit.view']])->assertUnprocessable();
    $this->actingAs($actor)->patchJson("/api/v1/admin/roles/{$manager->id}/permissions", ['permissions' => ['core.users.view', 'core.users.manage_roles', 'core.roles.manage', 'core.audit.view']])->assertUnprocessable();

    // Within their own permissions is fine.
    $this->actingAs($actor)->patchJson("/api/v1/admin/users/{$target->id}/permissions", ['permissions' => ['core.users.view']])->assertOk();
});

test('permissions lent by an elevation cannot be used to grant a permanent role', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $manager = Role::create(['name' => 'manager', 'guard_name' => 'web']);
    $manager->givePermissionTo(['core.users.manage_roles']);
    $lent = Role::create(['name' => 'lent', 'guard_name' => 'web']);
    $lent->givePermissionTo(['core.users.view', 'core.audit.view']);
    $target = User::factory()->create();
    $target->assignRole($manager);

    $this->actingAs($admin)->postJson("/api/v1/admin/users/{$target->id}/elevate", ['role' => 'lent', 'reason' => 'x', 'minutes' => 30])->assertCreated();

    $this->actingAs($target)->patchJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['manager', 'lent']])->assertUnprocessable();
    expect($target->fresh()->hasRole('lent'))->toBeFalse();
});
