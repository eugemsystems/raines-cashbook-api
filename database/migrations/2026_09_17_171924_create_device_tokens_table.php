<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Push-notification device registry for the Flutter mobile client
     * (build plan — Flutter Mobile Support). Deliberately just a registry:
     * storing and associating tokens with a user is the part every push
     * provider needs regardless of which one is wired up later (FCM,
     * APNs, OneSignal, ...) — actually sending a push is a separate,
     * provider-specific integration this kit doesn't take a dependency on.
     */
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token')->unique();
            $table->string('platform');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
    }
};
