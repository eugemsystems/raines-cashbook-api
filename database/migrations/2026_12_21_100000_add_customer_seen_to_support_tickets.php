<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            // The newest message the customer has seen; a message id, so two replies in one second cannot be confused.
            $table->unsignedBigInteger('customer_seen_id')->nullable()->after('assigned_to');
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->dropColumn('customer_seen_id');
        });
    }
};
