<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * A brand-new permission (config/modules.php's `todos` module entry)
     * needs a real row before any role can be granted it — `PermissionSeeder`
     * (run via composer's post-deploy hook) covers a real deploy, but a
     * fresh test database only ever runs migrations, never the seeder, so
     * the permission has to exist here too — same convention as
     * `2026_09_20_082644_split_settings_permission_into_per_page_permissions.php`.
     */
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            'name' => 'todos.settings.manage',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'todos.settings.manage')->where('guard_name', 'web')->delete();
    }
};
