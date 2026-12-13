<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Currency per cashbook (hotfix Dec 2026, "Currency Lite"). Additive only:
 * - businesses.extra_currencies: the other currencies a business works in besides its main one (empty = none).
 * - books.currency: every entry in a cashbook is in this currency. Back-filled with the business's own currency,
 *   so every existing figure keeps its meaning.
 * Money accounts, entries, invoices, payments and cash-ups already carry a `currency` column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->json('extra_currencies')->nullable();
        });

        Schema::table('books', function (Blueprint $table) {
            $table->char('currency', 3)->nullable();
        });

        $filled = DB::table('books')->whereNull('currency')->update([
            'currency' => DB::raw('(select businesses.currency from businesses where businesses.id = books.business_id)'),
        ]);

        Log::info("Currency per cashbook: back-filled {$filled} cashbooks with their business's currency.");
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('extra_currencies');
        });
    }
};
