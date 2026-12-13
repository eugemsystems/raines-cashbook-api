<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('title', 150);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('help_articles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->foreignId('category_id')->constrained('help_categories')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('body_md');
            $table->boolean('is_published')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['category_id', 'is_published', 'sort']);
        });

        Schema::create('changelog_entries', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('body_md');
            $table->string('badge', 20)->nullable(); // new | improved | fixed
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index('published_at');
        });

        Schema::create('user_changelog_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('last_read_at');
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject', 200);
            $table->string('status', 12)->default('open'); // open|pending|resolved|closed
            $table->string('priority', 8)->default('normal'); // low|normal|high
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_reply_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'priority']);
            $table->index('user_id');
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_staff')->default(false);
            $table->boolean('is_internal')->default(false); // staff-only note, never shown to the client
            $table->text('body');
            $table->timestamps();

            $table->index('ticket_id');
        });

        Schema::create('coach_conversations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'user_id']);
        });

        Schema::create('coach_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('coach_conversations')->cascadeOnDelete();
            $table->string('role', 10); // user|assistant
            $table->json('content'); // blocks: {type: text|chart|table, ...}
            $table->json('tool_calls')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestamps();

            $table->index('conversation_id');
        });

        Schema::create('coach_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7); // 2026-12
            $table->unsignedInteger('messages')->default(0);
            $table->unsignedBigInteger('tokens')->default(0);
            $table->timestamps();

            $table->unique(['business_id', 'month']);
        });
    }

    public function down(): void
    {
        foreach (['coach_usage', 'coach_messages', 'coach_conversations', 'support_messages', 'support_tickets', 'user_changelog_reads', 'changelog_entries', 'help_articles', 'help_categories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
