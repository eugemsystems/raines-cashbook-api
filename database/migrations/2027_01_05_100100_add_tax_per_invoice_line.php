<?php

use App\Services\Cashbooks\DefaultTaxCodes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Tax per invoice line (hotfix Dec 2026). Additive only:
 * - tax_codes.zimra_tax_id: the ZIMRA tax this code is sent as (null = matched by rate and type from the device's tax table).
 * - tax_codes.effective_from: from when the rate applies (informational for now).
 * - sales_documents.prices_include_tax: whether line prices were typed with tax in them (default: without, as before).
 * Each business gets editable Standard, Zero-rated and Exempt codes if it does not have codes with those names yet.
 * Old invoices keep their one "Tax %" and print as before; line tax codes live in the items JSON (`tax_code_id`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_codes', function (Blueprint $table) {
            $table->unsignedInteger('zimra_tax_id')->nullable();
            $table->date('effective_from')->nullable();
        });

        Schema::table('sales_documents', function (Blueprint $table) {
            $table->boolean('prices_include_tax')->default(false);
        });

        $added = 0;

        foreach (DB::table('businesses')->pluck('id') as $id) {
            $added += DefaultTaxCodes::seedFor((int) $id);
        }

        Log::info("Tax per invoice line: added {$added} default tax codes.");
    }

    public function down(): void
    {
        Schema::table('sales_documents', function (Blueprint $table) {
            $table->dropColumn('prices_include_tax');
        });

        Schema::table('tax_codes', function (Blueprint $table) {
            $table->dropColumn(['zimra_tax_id', 'effective_from']);
        });
    }
};
