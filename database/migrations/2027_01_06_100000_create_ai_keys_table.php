<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Several API keys per AI provider: questions are spread across them, and a key that hits its limit rests while the others answer. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_keys', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('provider', 20);            // gemini | anthropic | groq
            $table->string('label', 80);
            $table->text('secret');                    // encrypted
            $table->boolean('is_active')->default(true);
            $table->timestamp('rest_until')->nullable(); // set when the provider says the key reached its limit or refused it
            $table->string('last_error', 255)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->date('uses_on')->nullable();
            $table->unsignedInteger('uses_today')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['provider', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_keys');
    }
};
