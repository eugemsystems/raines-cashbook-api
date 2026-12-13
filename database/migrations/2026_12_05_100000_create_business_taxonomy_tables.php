<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_categories', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name')->unique();
            $table->string('icon_key')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('business_subcategories', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_category_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_category_id', 'name']);
        });

        Schema::create('business_types', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name')->unique();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Default entry categories / payment modes copied into a new business
        // (Phase 2 creates the destination tables). A null business_category_id
        // means "applies to every business".
        Schema::create('category_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_category_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind', 4)->default('both'); // in | out | both
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('payment_mode_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_category_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_mode_templates');
        Schema::dropIfExists('category_templates');
        Schema::dropIfExists('business_types');
        Schema::dropIfExists('business_subcategories');
        Schema::dropIfExists('business_categories');
    }
};
