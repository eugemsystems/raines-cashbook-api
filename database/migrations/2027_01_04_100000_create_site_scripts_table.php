<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Code pasted in the admin (a chat widget, analytics) that the customer website adds to its pages without a rebuild. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_scripts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 120);
            $table->text('code');
            $table->string('placement', 10)->default('body'); // head | body
            $table->string('pages', 12)->default('home');     // home | website | everywhere
            $table->boolean('needs_consent')->default(true);  // load only after "Accept all" on the cookie popup
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_scripts');
    }
};
