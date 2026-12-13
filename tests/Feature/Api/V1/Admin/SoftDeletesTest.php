<?php

use App\Models\AuditLog;
use App\Models\IpAllowlistEntry;
use App\Models\Role;
use App\Models\User;
use App\UserStatus;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['two_factor_confirmed_at' => null]);
    $this->admin->assignRole('super-admin');
});

function confirmedSession(): array
{
    return ['auth.password_confirmed_at' => now()->unix()];
}

test('deleting a user soft-deletes it: hidden from the list, visible in the trash', function () {
    $target = User::factory()->create(['status' => UserStatus::Active]);

    $this->actingAs($this->admin)->withSession(confirmedSession())
        ->deleteJson("/api/v1/admin/users/{$target->id}", [], ['Referer' => 'http://localhost'])
        ->assertNoContent();

    expect(User::find($target->id))->toBeNull()
        ->and(User::withTrashed()->find($target->id)->deleted_at)->not->toBeNull();

    $active = collect($this->actingAs($this->admin)->getJson('/api/v1/admin/users')->json('data'));
    expect($active->pluck('id'))->not->toContain($target->id);

    $trash = collect($this->actingAs($this->admin)->getJson('/api/v1/admin/users?trashed=only')->json('data'));
    expect($trash->pluck('id'))->toContain($target->id)
        ->and($trash->firstWhere('id', $target->id)['deleted_at'])->not->toBeNull();
});

test('restoring a user brings it back active and is recorded in the audit log', function () {
    $target = User::factory()->create(['status' => UserStatus::Active]);
    $target->forceFill(['status' => UserStatus::Deactivated, 'deactivated_at' => now()])->save();
    $target->delete();

    $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$target->id}/restore")
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.deleted_at', null);

    $restored = User::find($target->id);
    expect($restored)->not->toBeNull()
        ->and($restored->deactivated_at)->toBeNull();

    $entry = AuditLog::where('event', 'admin.user.restored')->first();
    expect($entry)->not->toBeNull()
        ->and($entry->subject_id)->toBe($target->id)
        ->and($entry->causer_id)->toBe($this->admin->id);
});

test('a soft-deleted user cannot sign in', function () {
    $target = User::factory()->create(['status' => UserStatus::Active, 'password' => 'password']);
    $target->delete();

    $this->postJson('/api/v1/auth/login', ['email' => $target->email, 'password' => 'password'])
        ->assertUnprocessable();
});

test('restoring users needs core.users.delete', function () {
    $target = User::factory()->create();
    $target->delete();
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');

    $this->actingAs($helpdesk)->postJson("/api/v1/admin/users/{$target->id}/restore")->assertForbidden();

    expect(User::find($target->id))->toBeNull();
});

test('a deleted role is trashed, stops granting access, and restores with its grants intact', function () {
    $role = Role::create(['name' => 'billing-clerk', 'guard_name' => 'web']);
    $role->givePermissionTo('core.users.view');
    $clerk = User::factory()->create();
    $clerk->assignRole('billing-clerk');

    $this->actingAs($clerk)->getJson('/api/v1/admin/users')->assertOk();

    $this->actingAs($this->admin)->deleteJson("/api/v1/admin/roles/{$role->id}")->assertNoContent();

    expect(Role::withTrashed()->find($role->id)->deleted_at)->not->toBeNull();
    $this->actingAs($clerk->fresh())->getJson('/api/v1/admin/users')->assertForbidden();

    $names = collect($this->actingAs($this->admin)->getJson('/api/v1/admin/roles')->json('data'))->pluck('name');
    expect($names)->not->toContain('billing-clerk');

    $trashed = collect($this->actingAs($this->admin)->getJson('/api/v1/admin/roles?trashed=only')->json('data'));
    expect($trashed->pluck('name'))->toContain('billing-clerk');

    $this->actingAs($this->admin)->postJson("/api/v1/admin/roles/{$role->id}/restore")->assertOk();

    expect(AuditLog::where('event', 'admin.role.restored')->exists())->toBeTrue();
    $this->actingAs($clerk->fresh())->getJson('/api/v1/admin/users')->assertOk();
});

test('a removed allowlist entry stops applying and comes back when restored', function () {
    $entry = IpAllowlistEntry::create(['cidr' => '203.0.113.4', 'created_by_id' => $this->admin->id]);
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->getJson('/api/v1/admin/users')->assertForbidden();

    $this->actingAs($this->admin)->deleteJson("/api/v1/admin/ip-allowlist/{$entry->id}")->assertNoContent();
    expect(IpAllowlistEntry::withTrashed()->find($entry->id)->deleted_at)->not->toBeNull();

    // Empty allowlist fails open, so the previously blocked network gets through.
    $this->actingAs($level1->fresh())->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->getJson('/api/v1/admin/users')->assertOk();

    $trash = collect($this->actingAs($this->admin)->getJson('/api/v1/admin/ip-allowlist?trashed=only')->json('data'));
    expect($trash->pluck('cidr'))->toContain('203.0.113.4');

    $this->actingAs($this->admin)->postJson("/api/v1/admin/ip-allowlist/{$entry->id}/restore")->assertOk();

    expect(AuditLog::where('event', 'admin.ip_allowlist.restored')->exists())->toBeTrue();
    $this->actingAs($level1->fresh())->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->getJson('/api/v1/admin/users')->assertForbidden();
});
