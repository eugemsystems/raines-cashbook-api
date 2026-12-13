<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cash handed out against a one-time code: someone files a request, the collector is given the code, and the person
        // who holds the cash checks the code before handing it over. Only then does it become cash out in a cashbook.
        Schema::create('cash_collections', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('collector_name', 160);
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3);
            $table->string('notes', 1000)->nullable();
            $table->string('otp_hash'); // the code itself is shown once and never stored
            $table->timestamp('otp_expires_at');
            $table->unsignedTinyInteger('otp_attempts')->default(0);
            $table->string('status', 12)->default('pending'); // pending | issued | cancelled | expired | locked
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('entry_id')->nullable()->constrained('entries')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_collections');
    }
};
