<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Who owes me": credit given or taken, and what has been paid back. Not cash movements, so not in the ledger.
        Schema::create('credit_records', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('side', 10); // receivable (they owe us) | payable (we owe them)
            $table->string('kind', 8); // charge (credit given or taken) | payment
            $table->bigInteger('amount_minor');
            $table->string('currency', 3);
            $table->date('happened_on');
            $table->date('due_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('entry_id')->nullable()->constrained('entries')->nullOnDelete(); // the cash entry a payment put in a cashbook
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'contact_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_records');
    }
};
