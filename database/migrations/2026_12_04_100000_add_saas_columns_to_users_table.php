<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Phase 0 of docs/SAAS-BACKEND-PLAN.md — the per-user columns the bookkeeping
     * product needs. Staff vs client is NOT a column here: like the sibling
     * aichatbot project, a user with no account is staff (the `accounts` table and
     * `users.account_id` arrive with the billing port in Phase 3). `last_business_id`
     * deliberately has no foreign key yet — `businesses` does not exist until Phase 1,
     * which adds the constraint.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('country', 2)->nullable()->after('bio');
            $table->string('locale', 10)->nullable()->after('country');
            $table->timestamp('last_seen_at')->nullable()->after('locale');
            $table->timestamp('onboarding_completed_at')->nullable()->after('last_seen_at');
            $table->unsignedBigInteger('last_business_id')->nullable()->index()->after('onboarding_completed_at');
            $table->json('signup_source')->nullable()->after('last_business_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['last_business_id']);
            $table->dropColumn(['country', 'locale', 'last_seen_at', 'onboarding_completed_at', 'last_business_id', 'signup_source']);
        });
    }
};
