<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Golden rule G12 / ADR-0001 — public ids are ULIDs, never sequential
     * integers. The bigint primary key stays (cheap joins, spatie/Sanctum
     * compatibility); `ulid` is the identifier that may leave the system.
     *
     * Three steps so it is safe on a populated table: add nullable, backfill
     * every existing row, then tighten to NOT NULL.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->char('ulid', 26)->nullable()->unique()->after('id');
        });

        DB::table('users')->whereNull('ulid')->orderBy('id')->select('id')->chunkById(500, function ($users): void {
            foreach ($users as $user) {
                DB::table('users')->where('id', $user->id)->update(['ulid' => Str::lower((string) Str::ulid())]);
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->char('ulid', 26)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['ulid']);
            $table->dropColumn('ulid');
        });
    }
};
