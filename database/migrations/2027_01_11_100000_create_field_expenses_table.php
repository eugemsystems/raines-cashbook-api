<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money a driver or delivery person spent in the field. Spent from the company's money it is posted to a cashbook at
        // once; spent from their own pocket it is owed back to them until an accountant pays it (and only then posted).
        Schema::create('field_expenses', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->nullable()->constrained('books')->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3);
            $table->string('description', 300);
            $table->string('paid_from', 10); // own_pocket | company
            $table->string('status', 12); // recorded (company money, posted) | owed | reimbursed
            $table->timestamp('spent_at');
            $table->foreignId('entry_id')->nullable()->constrained('entries')->nullOnDelete(); // the entry that posted it
            $table->foreignId('reimbursed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reimbursed_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_expenses');
    }
};
