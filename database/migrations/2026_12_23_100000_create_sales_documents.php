<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The quotes and invoices a business sends to its own customers (not Cashbook's subscription invoices).
        Schema::create('sales_documents', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 7); // quote | invoice
            $table->unsignedInteger('seq'); // INV-0001, QUO-0001: counted per business and kind
            $table->string('status', 10)->default('open'); // quote: open|accepted|declined|invoiced; invoice: open|void
            $table->date('issue_date');
            $table->date('due_date')->nullable(); // a quote's "valid until"
            $table->string('currency', 3);
            $table->json('items');
            $table->bigInteger('subtotal_minor');
            $table->unsignedInteger('tax_rate_bps')->default(0);
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('total_minor');
            $table->string('notes', 1000)->nullable();
            $table->string('share_token', 40)->unique(); // the customer's private link
            $table->foreignId('quote_id')->nullable()->constrained('sales_documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['business_id', 'kind', 'seq']);
        });

        Schema::table('credit_records', function (Blueprint $table) {
            $table->foreignId('sales_document_id')->nullable()->constrained('sales_documents')->nullOnDelete();
            $table->unsignedInteger('receipt_seq')->nullable(); // RCT-0001, for payments against an invoice
        });
    }

    public function down(): void
    {
        Schema::table('credit_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_document_id');
            $table->dropColumn('receipt_seq');
        });
        Schema::dropIfExists('sales_documents');
    }
};
