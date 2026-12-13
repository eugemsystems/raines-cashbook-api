<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            // The hour, on the business's own clock, when the owner is sent the day's figures. Null: not sent.
            $table->unsignedTinyInteger('daily_summary_hour')->nullable()->index();
            $table->boolean('daily_summary_skip_quiet')->default(true);
            $table->date('daily_summary_sent_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->dropIndex(['daily_summary_hour']);
            $table->dropColumn(['daily_summary_hour', 'daily_summary_skip_quiet', 'daily_summary_sent_on']);
        });
    }
};
