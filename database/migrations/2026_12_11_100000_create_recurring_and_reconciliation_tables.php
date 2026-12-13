<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_rules', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('kind', 10)->default('entry'); // entry|transfer
            $table->json('template'); // entry or transfer fields, in the same shape the entry/transfer API takes
            $table->string('frequency', 10); // daily|weekly|monthly|yearly
            $table->unsignedSmallInteger('interval')->default(1);
            $table->unsignedTinyInteger('by_weekday')->nullable(); // 1 (Mon) .. 7 (Sun)
            $table->unsignedTinyInteger('by_monthday')->nullable(); // 1..31, clamped to the month's last day
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('max_occurrences')->nullable();
            $table->unsignedInteger('occurrences_count')->default(0);
            $table->date('next_run_on')->nullable();
            $table->string('status', 10)->default('active'); // active|paused|ended
            $table->boolean('auto_post')->default(true); // false: create a pending occurrence that needs approval
            $table->string('catch_up', 12)->default('post_all'); // skip|post_all|post_latest
            $table->timestamp('last_run_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'next_run_on']);
            $table->index('business_id');
        });

        Schema::create('recurring_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('recurring_rules')->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->date('occurrence_date');
            $table->string('status', 10); // posted|pending|skipped|failed
            $table->foreignId('entry_id')->nullable()->constrained('entries')->nullOnDelete();
            $table->unsignedBigInteger('transfer_id')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamps();

            $table->unique(['rule_id', 'occurrence_date']); // idempotent: one row per rule and day, however often the runner fires
        });

        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('money_account_id')->constrained('money_accounts')->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->bigInteger('opening_balance_minor')->default(0);
            $table->bigInteger('closing_balance_minor');
            $table->string('source', 10)->default('manual'); // upload|feed|manual
            $table->string('status', 10)->default('open'); // open|reconciled
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'money_account_id']);
        });

        Schema::create('statement_lines', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('statement_id')->constrained('bank_statements')->cascadeOnDelete();
            $table->foreignId('money_account_id')->constrained('money_accounts')->restrictOnDelete();
            $table->date('posted_on');
            $table->string('description', 500)->default('');
            $table->string('reference', 120)->nullable();
            $table->bigInteger('amount_minor'); // signed: credit +, debit -
            $table->bigInteger('balance_after_minor')->nullable();
            $table->char('fingerprint', 40);
            $table->string('match_status', 14)->default('unmatched'); // unmatched|suggested|matched|ignored|created_entry
            $table->timestamps();

            $table->unique(['money_account_id', 'fingerprint']); // the same statement line cannot be imported twice
            $table->index(['statement_id', 'posted_on']);
        });

        Schema::create('reconciliations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('money_account_id')->constrained('money_accounts')->restrictOnDelete();
            $table->foreignId('statement_id')->constrained('bank_statements')->restrictOnDelete();
            $table->string('status', 12)->default('draft'); // draft|in_progress|completed|reopened
            $table->bigInteger('statement_closing_minor');
            $table->bigInteger('cleared_balance_minor')->nullable();
            $table->bigInteger('variance_minor')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'money_account_id', 'status']);
        });

        Schema::create('reconciliation_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reconciliation_id')->constrained('reconciliations')->cascadeOnDelete();
            $table->foreignId('statement_line_id')->constrained('statement_lines')->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained('entries')->cascadeOnDelete();
            $table->bigInteger('allocated_minor'); // signed like the line; supports 1 line - N entries and N lines - 1 entry
            $table->string('method', 10); // exact|rule|fuzzy|combo|ai|manual
            $table->decimal('confidence', 4, 3)->nullable();
            $table->string('status', 10)->default('suggested'); // suggested|confirmed|rejected
            $table->timestamps();

            $table->unique(['statement_line_id', 'entry_id']);
            $table->index('entry_id');
        });
    }

    public function down(): void
    {
        foreach (['reconciliation_matches', 'reconciliations', 'statement_lines', 'bank_statements', 'recurring_occurrences', 'recurring_rules'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
