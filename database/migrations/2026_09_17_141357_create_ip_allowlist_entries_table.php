<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Build plan Section 6.7 — restricts the admin panel to specific
     * networks. Deliberately fail-open: an empty table means no
     * restriction at all (EnsureIpIsAllowlisted), so installing this kit
     * never locks anyone out by default. `super-admin`/`level1` always
     * bypass it regardless of this table's contents — same break-glass
     * reasoning as every other Gate::before exemption in this app — so
     * only a `level2`-5 (e.g. delegated helpdesk) session can ever be
     * blocked by it.
     */
    public function up(): void
    {
        Schema::create('ip_allowlist_entries', function (Blueprint $table) {
            $table->id();
            $table->string('cidr');
            $table->string('label')->nullable();
            $table->foreignId('created_by_id');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ip_allowlist_entries');
    }
};
