<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // End of day: what should be in the till, what was counted, and what was taken out of it.
        Schema::create('cash_ups', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('currency', 3);
            $table->bigInteger('opening_minor');
            $table->bigInteger('cash_in_minor'); // as the cashbook stood when the till was counted
            $table->bigInteger('cash_out_minor');
            $table->bigInteger('counted_minor');
            $table->bigInteger('collected_minor')->default(0);
            $table->string('collected_by', 100)->nullable();
            $table->json('payment_mode_ids'); // which payments are cash in the till
            $table->boolean('include_unmarked')->default(true);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['book_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_ups');
    }
};
