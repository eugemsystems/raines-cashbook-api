<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

function renameMigration(): Migration
{
    return require database_path('migrations/2026_09_19_180000_rename_permissions_to_core_namespace.php');
}

test('every permission the kit seeds is namespaced under core or a registered module', function () {
    $this->seed(PermissionSeeder::class);

    $names = Permission::query()->pluck('name');

    // A module's own permissions are namespaced under its own key instead
    // of `core` (config/modules.php's documented convention) — `todos` is
    // the first module to actually define one.
    $modulePrefixes = implode('|', array_map(
        fn (string $key): string => preg_quote($key, '/'),
        array_keys(config('modules.modules')),
    ));

    expect($names)->toHaveCount(83)
        ->and($names->reject(fn (string $name): bool => preg_match("/^(core|{$modulePrefixes})\.[a-z_]+\.[a-z0-9_]+$/", $name) === 1))
        ->toBeEmpty();
});

test('renaming keeps existing role and direct user grants attached', function () {
    Permission::findOrCreate('users.view');
    Permission::findOrCreate('audit-log.view');
    $role = Role::findOrCreate('billing-clerk');
    $role->givePermissionTo('users.view');
    $user = User::factory()->create();
    $user->givePermissionTo('audit-log.view');

    renameMigration()->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(Permission::where('name', 'users.view')->exists())->toBeFalse()
        ->and($role->fresh()->hasPermissionTo('core.users.view'))->toBeTrue()
        ->and($user->fresh()->hasPermissionTo('core.audit.view'))->toBeTrue();
});

test('renaming folds grants into a permission that already exists under the new name', function () {
    Permission::findOrCreate('roles.manage');
    $existing = Permission::findOrCreate('core.roles.manage');
    $role = Role::findOrCreate('delegate');
    $role->givePermissionTo('roles.manage');
    $user = User::factory()->create();
    $user->givePermissionTo('roles.manage');

    renameMigration()->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(Permission::where('name', 'roles.manage')->exists())->toBeFalse()
        ->and(Permission::where('name', 'core.roles.manage')->count())->toBe(1)
        ->and($role->fresh()->hasPermissionTo($existing->name))->toBeTrue()
        ->and($user->fresh()->hasPermissionTo($existing->name))->toBeTrue();
});

test('the rename can be reversed', function () {
    Permission::findOrCreate('core.users.manage_roles');

    renameMigration()->down();

    expect(Permission::where('name', 'users.manage-roles')->exists())->toBeTrue()
        ->and(Permission::where('name', 'core.users.manage_roles')->exists())->toBeFalse();
});
