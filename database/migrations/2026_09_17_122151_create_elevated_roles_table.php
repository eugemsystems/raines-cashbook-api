<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Build plan Section 6.3 — just-in-time elevation: an admin temporarily
     * grants a user the same authority as `level1`/`super-admin` (checked
     * live in AppServiceProvider's Gate::before, not by touching spatie's
     * role tables) for a bounded window, instead of a permanent role
     * assignment. `ended_at` with a null `ended_by_id` means the grant
     * auto-expired rather than being revoked early by an admin.
     */
    public function up(): void
    {
        Schema::create('elevated_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('granted_by_id');
            $table->string('reason');
            $table->timestamp('expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by_id')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('elevated_roles');
    }
};
