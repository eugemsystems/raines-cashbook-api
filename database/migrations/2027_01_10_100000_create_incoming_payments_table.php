<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money the Raines shop system reports (orders, layby instalments, refunds). Nothing becomes a cashbook entry
        // until an accountant approves it and chooses the cashbook.
        Schema::create('incoming_payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('source', 30)->default('raines');
            $table->string('external_id', 120); // the sender's own id: a retried webhook never duplicates
            $table->string('event', 40); // order.cash_received | order.payment_received | layby.payment_received | refund.paid
            $table->string('direction', 3); // in | out
            $table->string('method', 20)->nullable(); // cash | bank | card | mobile | wallet
            $table->string('order_number', 60)->nullable()->index();
            $table->decimal('amount', 15, 2);
            $table->decimal('order_total', 15, 2)->nullable();
            $table->string('currency', 3);
            $table->string('branch', 80)->nullable();
            $table->string('customer', 160)->nullable();
            $table->string('reference', 160)->nullable();
            $table->text('description');
            $table->json('details')->nullable(); // the full information as sent
            $table->string('status', 12)->default('pending'); // pending | flagged | approved | rejected
            $table->string('flag_reason', 200)->nullable();
            $table->string('review_note', 300)->nullable();
            $table->foreignId('book_id')->nullable()->constrained('books')->nullOnDelete();
            $table->foreignId('entry_id')->nullable()->constrained('entries')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'source', 'external_id']);
            $table->index(['business_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incoming_payments');
    }
};
