<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * `core.settings.manage` was one permission for every settings page. It is
     * replaced by one permission per page, so a role can be trusted with the
     * mail settings but not branding. Nobody loses access in the swap: every
     * role and user that held the old permission is given all of the new ones,
     * and an admin can then narrow them from the Roles & Permissions page.
     *
     * @var list<string>
     */
    private const NEW = [
        'core.branding.manage',
        'core.mail.manage',
        'core.sign_in.manage',
        'core.compliance.manage',
        'core.security_policy.manage',
        'core.communications.manage',
        'core.modules.manage',
        'core.tables.manage',
        'core.appearance.manage',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $old = DB::table('permissions')->where('name', 'core.settings.manage')->where('guard_name', 'web')->first();

            $newIds = [];

            foreach (self::NEW as $name) {
                $row = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->first();

                $newIds[] = $row->id ?? DB::table('permissions')->insertGetId([
                    'name' => $name,
                    'guard_name' => 'web',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($old === null) {
                return;
            }

            foreach (DB::table('role_has_permissions')->where('permission_id', $old->id)->pluck('role_id') as $roleId) {
                foreach ($newIds as $permissionId) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }
            }

            foreach (DB::table('model_has_permissions')->where('permission_id', $old->id)->get() as $grant) {
                foreach ($newIds as $permissionId) {
                    DB::table('model_has_permissions')->insertOrIgnore([
                        'permission_id' => $permissionId,
                        'model_type' => $grant->model_type,
                        'model_id' => $grant->model_id,
                    ]);
                }
            }

            DB::table('role_has_permissions')->where('permission_id', $old->id)->delete();
            DB::table('model_has_permissions')->where('permission_id', $old->id)->delete();
            DB::table('permissions')->where('id', $old->id)->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};
