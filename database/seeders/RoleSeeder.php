<?php

namespace Database\Seeders;

use App\Enums\BusinessRole;
use App\Models\Role;
use App\Services\Businesses\TeamRoles;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * `super-admin` is the only role with an unconditional bypass (see
     * AppServiceProvider's Gate::before). Every other role — level1
     * included — is an ordinary, editable role that only holds the
     * permissions assigned to it, from the defaults below on first creation.
     */
    private const ROLES = [
        'super-admin',
        'level1',
        'level2',
        'level3',
        'level4',
        'level5',
        'finance',
        'support',
        // Roles a business gives its members (see App\Services\Businesses\TeamRoles).
        'primary_admin',
        'admin',
        'accountant',
        'bookkeeper',
        'employee',
        'viewer',
        'field_staff',
    ];

    /**
     * Default permissions per role, applied ONLY when the role is first
     * created — re-running the seeder never overwrites permissions an admin
     * has since edited through the Roles & Permissions page.
     *
     * level1: broad day-to-day administration, but deliberately without
     * role/permission management, impersonation, elevation, IP allowlist
     * or system settings. level2: the delegated helpdesk tier.
     *
     * @var array<string, list<string>>
     */
    public const DEFAULT_PERMISSIONS = [
        'level1' => [
            'core.dashboard.view_overview',
            'core.users.view',
            'core.users.create',
            'core.users.update',
            'core.users.moderate',
            'core.users.block',
            'core.users.delete',
            'core.users.manage_roles',
            'core.users.disable_2fa',
            'core.audit.view',
        ],
        'level2' => [
            'core.users.view',
            'core.users.moderate',
        ],
        // Customer support: help people through the support desk and the help articles.
        'support' => [
            'support.tickets.manage',
            'content.articles.manage',
        ],
    ];

    /**
     * Calls PermissionSeeder itself (idempotent) rather than relying on
     * DatabaseSeeder's call order — plenty of tests seed this class directly,
     * and syncPermissions() throws if a named permission doesn't exist yet.
     */
    public function run(): void
    {
        $this->call(PermissionSeeder::class);

        foreach (self::ROLES as $name) {
            // A role an admin has deleted stays deleted (it can be restored from the Roles page).
            if (Role::onlyTrashed()->where('name', $name)->where('guard_name', 'web')->exists()) {
                continue;
            }

            $role = Role::findOrCreate($name);

            if ($role->wasRecentlyCreated && isset(self::DEFAULT_PERMISSIONS[$name])) {
                $role->syncPermissions(self::DEFAULT_PERMISSIONS[$name]);
            }

            if ($role->wasRecentlyCreated && in_array($name, BusinessRole::BUILT_IN, true)) {
                $role->syncPermissions(array_map(
                    fn (string $c): string => TeamRoles::permissionFor($c),
                    config('business_permissions.roles.'.$name, []),
                ));
            }
        }
    }
}
