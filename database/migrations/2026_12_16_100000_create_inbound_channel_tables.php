<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('email_token', 32)->unique(); // <token>@in.<domain>
            $table->boolean('email_enabled')->default(true);
            $table->boolean('whatsapp_enabled')->default(false);
            $table->json('allowed_senders')->nullable(); // email addresses; empty = team members only
            $table->boolean('auto_accept')->default(false);
            $table->decimal('auto_accept_confidence', 4, 3)->default(0.9);
            $table->foreignId('default_book_id')->nullable()->constrained('books')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('inbox_items', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 10); // email|whatsapp|upload
            $table->string('sender', 190)->nullable();
            $table->string('subject', 200)->nullable();
            $table->text('body')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name', 200)->nullable();
            $table->string('file_mime', 100)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->string('status', 14)->default('new'); // new|needs_review|accepted|rejected|failed
            $table->json('extracted')->nullable();
            $table->decimal('confidence', 4, 3)->default(0);
            $table->foreignId('entry_id')->nullable()->constrained('entries')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->string('external_id', 120)->nullable(); // provider message id: webhook retries never duplicate
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'external_id']);
            $table->index(['business_id', 'status', 'id']);
        });

        Schema::create('bank_connections', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('money_account_id')->constrained('money_accounts')->cascadeOnDelete();
            $table->string('provider', 30);
            $table->text('consent_ref'); // encrypted
            $table->string('status', 10)->default('active'); // active|expired|revoked|error
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('last_error', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_connections');
        Schema::dropIfExists('inbox_items');
        Schema::dropIfExists('inbox_settings');
    }
};
