<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Simple stock: what the business sells, and every movement of it. Quantities are thousandths, so "2.5 kg" is 2500.
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('sku', 60)->nullable();
            $table->string('unit', 20)->default('each');
            $table->bigInteger('price_minor')->default(0); // usual selling price
            $table->bigInteger('avg_cost_minor')->default(0); // what one unit cost on average, kept up to date by purchases
            $table->bigInteger('low_at_milli')->nullable(); // warn when this much or less is left
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'name']);
        });

        Schema::create('stock_moves', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // opening | purchase | sale | adjust
            $table->bigInteger('qty_milli'); // signed: sales and losses are negative
            $table->bigInteger('unit_price_minor')->nullable(); // what a unit sold for
            $table->bigInteger('unit_cost_minor')->nullable(); // what a unit cost: paid for a purchase, the average at the time of a sale
            $table->date('happened_on');
            $table->string('note', 500)->nullable();
            $table->foreignId('entry_id')->nullable()->constrained('entries')->nullOnDelete(); // the cash entry this put in a cashbook
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'happened_on']);
            $table->index(['business_id', 'kind', 'happened_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_moves');
        Schema::dropIfExists('products');
    }
};
