<?php

use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * `level1` used to bypass every permission check by name; it is now an
     * ordinary role that only holds assigned permissions. An install that
     * predates the change has a level1 role with no permissions at all, so
     * give it the same defaults a fresh seed would — but only if it holds
     * none (never overwrite an admin's own edits). Does nothing if the role
     * or permissions don't exist yet (a fresh database seeds them instead).
     */
    public function up(): void
    {
        $role = DB::table('roles')->where('name', 'level1')->where('guard_name', 'web')->first();

        if ($role === null || DB::table('role_has_permissions')->where('role_id', $role->id)->exists()) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', RoleSeeder::DEFAULT_PERMISSIONS['level1'])
            ->pluck('id');

        foreach ($permissionIds as $permissionId) {
            DB::table('role_has_permissions')->insert(['permission_id' => $permissionId, 'role_id' => $role->id]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};
