<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('the role options include custom roles and exclude trashed ones', function () {
    Role::create(['name' => 'developer', 'guard_name' => 'web']);
    Role::create(['name' => 'retired', 'guard_name' => 'web'])->delete();
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $names = $this->actingAs($admin)->getJson('/api/v1/admin/role-options')->assertOk()->json('data');

    expect($names)->toContain('developer', 'super-admin', 'level1')->not->toContain('retired');
});

test('anyone who can view users can list the role names, without needing core.roles.manage', function () {
    $helpdesk = User::factory()->create();
    $helpdesk->assignRole('level2');

    $this->actingAs($helpdesk)->getJson('/api/v1/admin/role-options')->assertOk();
});

test('someone with no user permissions cannot list role names', function () {
    $this->actingAs(User::factory()->create())->getJson('/api/v1/admin/role-options')->assertForbidden();
});
