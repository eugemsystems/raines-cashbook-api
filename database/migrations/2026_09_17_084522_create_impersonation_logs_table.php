<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Build plan Section 6.5 — who impersonated whom, in what mode, why,
     * and for how long. Names/emails are snapshotted alongside the ids so
     * this stays legible even if one of the accounts is later deleted.
     */
    public function up(): void
    {
        Schema::create('impersonation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('impersonator_id')->nullable();
            $table->string('impersonator_name')->nullable();
            $table->string('impersonator_email')->nullable();
            $table->foreignId('target_id')->nullable();
            $table->string('target_name')->nullable();
            $table->string('target_email')->nullable();
            $table->string('mode');
            $table->string('reason');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();

            $table->index('impersonator_id');
            $table->index('target_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('impersonation_logs');
    }
};
