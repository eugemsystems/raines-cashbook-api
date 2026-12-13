<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables an admin can delete from the UI — each gets a `deleted_at`
     * so a deletion is recoverable (and recorded) rather than destructive.
     * Immutable/history tables (audit_logs, impersonation_logs, elevated_roles)
     * are deliberately excluded: they are never deleted by users.
     *
     * @var list<string>
     */
    private const TABLES = ['users', 'roles', 'ip_allowlist_entries'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->softDeletes();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropSoftDeletes();
            });
        }
    }
};
