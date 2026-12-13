<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An elevation now lends the permissions of one chosen role for its
     * window instead of blanket full access. Nullable so pre-existing rows
     * survive; a row without a role grants nothing.
     */
    public function up(): void
    {
        Schema::table('elevated_roles', function (Blueprint $table): void {
            $table->foreignId('role_id')->nullable()->after('user_id')->constrained('roles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('elevated_roles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('role_id');
        });
    }
};
