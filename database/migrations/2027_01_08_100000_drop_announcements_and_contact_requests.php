<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Announcements and the public contact form are gone. This destroys the data in those tables and cannot be rolled back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('contact_requests');
    }

    public function down(): void
    {
        // Intentionally empty.
    }
};
