<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Platform-wide reference rates: `provider` rows are written by fx:refresh, `admin` rows are manual overrides and win.
        Schema::create('fx_rates', function (Blueprint $table) {
            $table->id();
            $table->date('rate_date');
            $table->char('base', 3);
            $table->char('quote', 3);
            $table->decimal('rate', 20, 10); // units of quote per one unit of base
            $table->string('source', 10); // provider|admin
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['rate_date', 'base', 'quote', 'source']);
            $table->index(['base', 'quote', 'rate_date']);
        });

        Schema::create('insight_alerts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('severity', 8)->default('info'); // info|warning|critical
            $table->string('title', 200);
            $table->json('entry_ids')->nullable(); // ulids
            $table->json('evidence')->nullable();
            $table->char('fingerprint', 40); // what the alert is about: the same thing never alerts twice
            $table->string('status', 10)->default('open'); // open|dismissed|resolved
            $table->foreignId('dismissed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'fingerprint']);
            $table->index(['business_id', 'status', 'id']);
        });

        Schema::create('forecast_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('money_account_id')->constrained('money_accounts')->cascadeOnDelete();
            $table->date('made_on');
            $table->date('target_date'); // the day the projected balance is for (made_on + 30/60/90)
            $table->bigInteger('projected_minor');
            $table->bigInteger('low_minor');
            $table->bigInteger('high_minor');
            $table->bigInteger('actual_minor')->nullable(); // filled in once target_date has passed
            $table->timestamps();

            $table->unique(['money_account_id', 'made_on', 'target_date']);
        });
    }

    public function down(): void
    {
        foreach (['forecast_snapshots', 'insight_alerts', 'fx_rates'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
