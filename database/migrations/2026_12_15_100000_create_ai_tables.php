<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the assistant (rules, history or the model) proposed, and what the user did with it.
        Schema::create('entry_suggestions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // category|receipt|match
            $table->unsignedBigInteger('statement_line_id')->nullable();
            $table->char('input_hash', 40);
            $table->string('input', 200)->nullable();
            $table->json('suggestion');
            $table->decimal('confidence', 4, 3)->default(0);
            $table->string('source', 10); // rules|history|ai|none
            $table->string('status', 10)->default('pending'); // pending|accepted|rejected|edited
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'kind', 'input_hash']);
        });

        // One row per model call (or cached answer): quotas, cost view, acceptance metrics.
        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);
            $table->string('model', 60);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->boolean('cached')->default(false);
            $table->timestamp('created_at')->nullable();

            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
        Schema::dropIfExists('entry_suggestions');
    }
};
