<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cashbook is no longer a SaaS product: plans, billing, trials, referrals, accountant firms,
 * client notes/tags and the legal-document store are gone. This DESTROYS the data in those tables.
 * It cannot be rolled back.
 */
return new class extends Migration
{
    private const TABLES = [
        // children first
        'firm_clients', 'firm_members', 'firms',
        'account_client_tag', 'client_tags', 'client_notes',
        'billing_reminders', 'account_billing_events', 'trial_records',
        'invoice_counters', 'invoices',
        'legal_documents',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        foreach (['businesses', 'users'] as $table) {
            if (Schema::hasColumn($table, 'account_id')) {
                Schema::table($table, function (Blueprint $t): void {
                    $t->dropConstrainedForeignId('account_id');
                });
            }
        }

        Schema::dropIfExists('accounts');
        Schema::dropIfExists('plans');
    }

    public function down(): void
    {
        // Intentionally empty: the dropped data cannot be restored.
    }
};
