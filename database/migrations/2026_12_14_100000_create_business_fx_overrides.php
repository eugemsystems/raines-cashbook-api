<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A business's own exchange rate (for example its bank's rate) used instead of the platform rate when converting entries.
        Schema::create('business_fx_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->char('base', 3);
            $table->char('quote', 3);
            $table->decimal('rate', 20, 10); // units of quote per one unit of base
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'base', 'quote']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_fx_overrides');
    }
};
