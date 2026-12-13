<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->date('locked_until')->nullable(); // entries dated on or before this day (business timezone) are frozen
        });

        Schema::create('entry_rules', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->nullable()->constrained()->cascadeOnDelete(); // null = every book
            $table->string('name', 120);
            $table->unsignedSmallInteger('priority')->default(100); // lower runs first
            $table->boolean('enabled')->default(true);
            $table->boolean('stop_on_match')->default(true);
            $table->json('conditions'); // [{field, op, value}] all must match
            $table->json('actions'); // [{type, value}]
            $table->json('apply_on'); // create|import|statement|recurring
            $table->unsignedInteger('match_count')->default(0);
            $table->timestamp('last_matched_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'enabled', 'priority']);
        });

        Schema::create('rule_runs', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_id')->nullable()->constrained('entry_rules')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 10)->default('applied'); // applied|undone
            $table->unsignedInteger('changed_count')->default(0);
            $table->json('changes'); // {entryUlid: {field: previousValue}}
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_runs');
        Schema::dropIfExists('entry_rules');
        Schema::table('books', fn (Blueprint $table) => $table->dropColumn('locked_until'));
    }
};
