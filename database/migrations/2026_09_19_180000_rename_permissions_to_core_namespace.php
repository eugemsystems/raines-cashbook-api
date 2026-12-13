<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Build plan section 7.2 rule 1 — permission keys follow
     * `<module>.<resource>.<action>`. The kit's original keys belong to the
     * `core` module, so each one moves under `core.`.
     *
     * Renamed in place rather than deleted and re-created: spatie's pivot
     * tables (model_has_permissions, role_has_permissions) reference the
     * permission's id, so every existing role and direct user grant follows
     * the rename automatically. If the new name already exists (PermissionSeeder
     * ran before this migration), the old row's grants are folded into it.
     *
     * @var array<string, string>
     */
    private const RENAMES = [
        'dashboard.view-overview' => 'core.dashboard.view_overview',
        'users.view' => 'core.users.view',
        'users.create' => 'core.users.create',
        'users.update' => 'core.users.update',
        'users.moderate' => 'core.users.moderate',
        'users.block' => 'core.users.block',
        'users.delete' => 'core.users.delete',
        'users.manage-roles' => 'core.users.manage_roles',
        'users.impersonate' => 'core.users.impersonate',
        'users.elevate' => 'core.users.elevate',
        'users.disable-2fa' => 'core.users.disable_2fa',
        'roles.manage' => 'core.roles.manage',
        'settings.manage' => 'core.settings.manage',
        'audit-log.view' => 'core.audit.view',
        'elevations.manage' => 'core.elevations.manage',
        'ip-allowlist.manage' => 'core.ip_allowlist.manage',
    ];

    public function up(): void
    {
        $this->rename(self::RENAMES);
    }

    public function down(): void
    {
        $this->rename(array_flip(self::RENAMES));
    }

    /**
     * @param  array<string, string>  $map  old name => new name
     */
    private function rename(array $map): void
    {
        DB::transaction(function () use ($map): void {
            foreach ($map as $from => $to) {
                $old = DB::table('permissions')->where('name', $from)->where('guard_name', 'web')->first();

                if ($old === null) {
                    continue;
                }

                $new = DB::table('permissions')->where('name', $to)->where('guard_name', 'web')->first();

                if ($new === null) {
                    DB::table('permissions')->where('id', $old->id)->update(['name' => $to]);

                    continue;
                }

                $this->foldInto((int) $old->id, (int) $new->id);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Move every grant held on the old permission onto the new one (skipping
     * grants the new one already has), then drop the old row.
     */
    private function foldInto(int $oldId, int $newId): void
    {
        foreach ($this->pivots() as [$table, $ownerColumns]) {
            $existing = DB::table($table)->where('permission_id', $newId)->get()
                ->map(fn (object $row): string => $this->ownerKey($row, $ownerColumns))
                ->all();

            foreach (DB::table($table)->where('permission_id', $oldId)->get() as $row) {
                if (in_array($this->ownerKey($row, $ownerColumns), $existing, true)) {
                    continue;
                }

                DB::table($table)->insert([...(array) $row, 'permission_id' => $newId]);
            }

            DB::table($table)->where('permission_id', $oldId)->delete();
        }

        DB::table('permissions')->where('id', $oldId)->delete();
    }

    /**
     * @return list<array{0: string, 1: list<string>}>
     */
    private function pivots(): array
    {
        return [
            ['role_has_permissions', ['role_id']],
            ['model_has_permissions', ['model_type', 'model_id']],
        ];
    }

    /**
     * @param  list<string>  $ownerColumns
     */
    private function ownerKey(object $row, array $ownerColumns): string
    {
        return implode('|', array_map(fn (string $column): string => (string) $row->{$column}, $ownerColumns));
    }
};
