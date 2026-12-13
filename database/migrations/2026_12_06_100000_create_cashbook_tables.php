<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('settings')->nullable();
            // Cached aggregates in the business base currency, transfers excluded (reconciled nightly).
            $table->bigInteger('cached_in_minor')->default(0);
            $table->bigInteger('cached_out_minor')->default(0);
            $table->unsignedInteger('cached_entries_count')->default(0);
            $table->timestamp('last_entry_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'archived_at']);
        });

        Schema::create('money_accounts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind', 20)->default('cash'); // cash|bank|mobile_money|petty_cash|card|other
            $table->char('currency', 3);
            $table->bigInteger('opening_balance_minor')->default(0);
            $table->date('opening_balance_date')->nullable();
            $table->string('institution')->nullable();
            $table->string('account_number_masked', 40)->nullable();
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sort')->default(0);
            // opening + sum(in) - sum(out) in the account's own currency (reconciled nightly).
            $table->bigInteger('cached_balance_minor')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'archived_at']);
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone_e164', 20)->nullable();
            $table->string('type', 10)->default('customer'); // customer|supplier
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'type']);
        });

        Schema::create('tax_codes', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 20);
            $table->unsignedInteger('rate_bps')->default(0); // 1500 = 15 %
            $table->string('kind', 12)->default('output'); // output|input|exempt|zero_rated
            $table->boolean('inclusive_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'code']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind', 4)->default('both'); // in|out|both
            $table->string('code', 30)->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('class', 12)->nullable(); // income|expense|asset|liability|equity|transfer|other
            $table->foreignId('default_tax_code_id')->nullable()->constrained('tax_codes')->nullOnDelete();
            $table->string('export_code', 30)->nullable();
            $table->boolean('is_seeded')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'archived_at']);
            $table->unique(['business_id', 'code']);
        });

        Schema::create('payment_modes', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_seeded')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'archived_at']);
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->timestamps();

            $table->unique(['business_id', 'name']);
        });

        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->nullable()->constrained()->cascadeOnDelete(); // null = all books
            $table->string('label', 80);
            $table->string('type', 10); // text|number|date|select|checkbox
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'book_id']);
        });

        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_account_id')->constrained('money_accounts')->restrictOnDelete();
            $table->foreignId('to_account_id')->constrained('money_accounts')->restrictOnDelete();
            $table->bigInteger('amount_from_minor');
            $table->bigInteger('amount_to_minor');
            $table->decimal('fx_rate', 20, 10)->nullable();
            $table->bigInteger('fee_minor')->default(0);
            $table->foreignId('fee_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'occurred_at']);
        });

        Schema::create('entries', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->constrained('money_accounts')->restrictOnDelete();
            $table->unsignedSmallInteger('type'); // 1 = cash in, 2 = cash out
            $table->bigInteger('amount_minor'); // gross, in the account currency; > 0
            $table->char('currency', 3);
            $table->decimal('fx_rate', 20, 10)->nullable(); // account currency -> base; null when same
            $table->bigInteger('base_amount_minor'); // snapshotted at entry time
            $table->timestamp('entry_at');
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_mode_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tax_code_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('net_amount_minor')->nullable();
            $table->bigInteger('tax_amount_minor')->nullable();
            $table->string('remarks', 1000)->nullable();
            $table->json('custom')->nullable();
            $table->string('source', 12)->default('manual'); // manual|import|api|duplicate|transfer|...
            $table->unsignedBigInteger('transfer_id')->nullable();
            $table->boolean('is_transfer')->default(false); // excluded from income/expense totals
            // Reserved for later phases (reconciliation, recurring, inbox, imports); no FK until those tables exist.
            $table->timestamp('cleared_at')->nullable();
            $table->unsignedBigInteger('reconciliation_id')->nullable();
            $table->unsignedBigInteger('recurring_rule_id')->nullable();
            $table->unsignedBigInteger('inbox_item_id')->nullable();
            $table->unsignedBigInteger('import_batch_id')->nullable();
            $table->unsignedInteger('version')->default(1); // optimistic lock
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['book_id', 'entry_at', 'id']);
            $table->index(['business_id', 'entry_at']);
            $table->index(['account_id', 'entry_at']);
            $table->index(['book_id', 'category_id']);
            $table->index(['book_id', 'contact_id']);
            $table->index(['book_id', 'payment_mode_id']);
            $table->index('transfer_id');
        });

        Schema::create('entry_tag', function (Blueprint $table) {
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['entry_id', 'tag_id']);
        });

        // Append-only, hash-chained per business (docs §21.7). Never updated or deleted by the app.
        Schema::create('entry_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('entry_id');
            $table->unsignedInteger('version');
            $table->string('action', 12); // created|updated|deleted|restored|moved
            $table->json('changes');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('prev_hash', 64)->nullable();
            $table->string('hash', 64);
            $table->timestamp('created_at');

            $table->index(['entry_id', 'version']);
            $table->index(['business_id', 'id']);
        });

        $this->addIndexes();
    }

    private function addIndexes(): void
    {
        // Unique names per business, case-insensitive, among live rows (SQLite and PostgreSQL).
        foreach (['books', 'money_accounts'] as $table) {
            DB::statement("CREATE UNIQUE INDEX {$table}_business_lower_name_unique ON {$table} (business_id, lower(name)) WHERE deleted_at IS NULL");
        }

        foreach (['categories', 'payment_modes'] as $table) {
            DB::statement("CREATE UNIQUE INDEX {$table}_business_lower_name_unique ON {$table} (business_id, lower(name)) WHERE archived_at IS NULL");
        }

        // A business has exactly one default money account.
        DB::statement('CREATE UNIQUE INDEX money_accounts_one_default ON money_accounts (business_id) WHERE is_default = '.(DB::getDriverName() === 'pgsql' ? 'true' : '1').' AND deleted_at IS NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE entries ADD CONSTRAINT entries_amount_positive CHECK (amount_minor > 0)');
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX entries_remarks_trgm ON entries USING gin (remarks gin_trgm_ops)');
            // The ledger of changes can only grow.
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION entry_revisions_append_only() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'entry_revisions is append-only';
                END;
                $$ LANGUAGE plpgsql;
                CREATE TRIGGER entry_revisions_no_change BEFORE UPDATE OR DELETE ON entry_revisions
                    FOR EACH ROW EXECUTE FUNCTION entry_revisions_append_only();
            SQL);
        }
    }

    public function down(): void
    {
        foreach (['entry_revisions', 'entry_tag', 'entries', 'transfers', 'custom_fields', 'tags', 'payment_modes', 'categories', 'tax_codes', 'contacts', 'money_accounts', 'books'] as $table) {
            Schema::dropIfExists($table);
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS entry_revisions_append_only()');
        }
    }
};
