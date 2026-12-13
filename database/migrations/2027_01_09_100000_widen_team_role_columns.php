<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A member's role is now the name of a role on the Roles & Permissions page, which can be longer than the old fixed names. */
    public function up(): void
    {
        // Fresh installs already have the wide column (and SQLite, used only by tests, would lose its partial index on a rebuild).
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        foreach (['business_members', 'business_invitations'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->string('role', 120)->change());
        }
    }

    public function down(): void {}
};
