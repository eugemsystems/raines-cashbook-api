<?php

use App\Models\AuditLog;
use App\Models\IpAllowlistEntry;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('an empty allowlist blocks no one, regardless of role', function () {
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');

    $this->actingAs($helpdesk)
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->getJson('/api/v1/admin/users')
        ->assertOk();
});

test('a non-admin helpdesk user is blocked from an IP not on the allowlist once one exists', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    IpAllowlistEntry::create(['cidr' => '203.0.113.4', 'created_by_id' => $admin->id]);

    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');

    $this->actingAs($helpdesk)
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->getJson('/api/v1/admin/users')
        ->assertForbidden();
});

test('a helpdesk user from an exactly listed IP is allowed through', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    IpAllowlistEntry::create(['cidr' => '203.0.113.4', 'created_by_id' => $admin->id]);

    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');

    $this->actingAs($helpdesk)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.4'])
        ->getJson('/api/v1/admin/users')
        ->assertOk();
});

test('a CIDR range matches any IP within it', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    IpAllowlistEntry::create(['cidr' => '203.0.113.0/24', 'created_by_id' => $admin->id]);

    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');

    $this->actingAs($helpdesk)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.200'])
        ->getJson('/api/v1/admin/users')
        ->assertOk();

    $this->actingAs($helpdesk)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.114.1'])
        ->getJson('/api/v1/admin/users')
        ->assertForbidden();
});

test('super-admin bypasses the allowlist entirely, even from an unlisted IP; level1 does not', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    IpAllowlistEntry::create(['cidr' => '203.0.113.4', 'created_by_id' => $admin->id]);

    $levelOne = User::factory()->create();
    $levelOne->assignRole('level1');

    $this->actingAs($admin)
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->getJson('/api/v1/admin/users')
        ->assertOk();

    $this->actingAs($levelOne)
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->getJson('/api/v1/admin/users')
        ->assertForbidden();
});

test('an admin can add and remove allowlist entries, with the removal audited', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $response = $this->actingAs($admin)->postJson('/api/v1/admin/ip-allowlist', [
        'cidr' => '203.0.113.0/24',
        'label' => 'Office network',
    ]);
    $response->assertCreated();
    $entryId = $response->json('data.id');

    expect(AuditLog::where('event', 'admin.ip_allowlist.added')->exists())->toBeTrue();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/ip-allowlist')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($admin)->deleteJson("/api/v1/admin/ip-allowlist/{$entryId}")->assertNoContent();

    expect(IpAllowlistEntry::find($entryId))->toBeNull();
    expect(AuditLog::where('event', 'admin.ip_allowlist.removed')->exists())->toBeTrue();
});

test('adding an invalid CIDR is rejected', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/ip-allowlist', ['cidr' => 'not-an-ip'])
        ->assertUnprocessable();

    $this->actingAs($admin)
        ->postJson('/api/v1/admin/ip-allowlist', ['cidr' => '203.0.113.0/99'])
        ->assertUnprocessable();
});

test('a non-admin cannot manage the allowlist', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/admin/ip-allowlist', ['cidr' => '203.0.113.4'])
        ->assertForbidden();

    $this->actingAs($user)->getJson('/api/v1/admin/ip-allowlist')->assertForbidden();
});

test('the allowlist bypass is a permission any role can hold, not a role name', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    IpAllowlistEntry::create(['cidr' => '203.0.113.4', 'created_by_id' => $admin->id]);

    $role = Role::create(['name' => 'developer', 'guard_name' => 'web']);
    $role->givePermissionTo('core.users.view');
    $developer = User::factory()->create();
    $developer->assignRole($role);

    $this->actingAs($developer)
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->getJson('/api/v1/admin/users')
        ->assertForbidden();

    $role->givePermissionTo('core.ip_allowlist.bypass');

    $this->actingAs($developer->fresh())
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->getJson('/api/v1/admin/users')
        ->assertOk();
});
