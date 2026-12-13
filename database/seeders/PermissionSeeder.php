<?php

namespace Database\Seeders;

use App\Services\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every permission listed in config/permissions.php — the only
 * place permissions are ever created. Nothing in the admin UI can create a
 * new permission (only assign existing ones to a role or a user), so this
 * seeder is the single source of truth for what permissions exist.
 */
class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Core plus every registered module — including disabled ones, so
        // role assignments survive a module being switched off and on.
        $groups = app(PermissionRegistry::class)->allGroups();

        $guard = config('auth.defaults.guard');

        // Straight to the table rather than Permission::findOrCreate(): that
        // looks names up in spatie's cached permission list, which is only
        // flushed by model events — and DatabaseSeeder runs under
        // WithoutModelEvents, so a second run in the same process (RoleSeeder
        // calls this seeder again) missed rows it had just created and
        // tried to insert them twice.
        foreach ($groups as $permissions) {
            foreach (array_keys($permissions) as $name) {
                Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => $guard]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
