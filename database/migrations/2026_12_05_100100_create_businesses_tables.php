<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            // Current Primary Admin. `account_id` (who pays) is added by the billing phase.
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->foreignId('business_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('business_subcategory_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('business_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->char('country', 2)->nullable();
            $table->string('staff_size', 10)->nullable(); // 1, 2-5, 6-10, 11-50, 50+
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('tax_number')->nullable();
            $table->string('registration_number')->nullable();
            $table->char('currency', 3);
            $table->string('timezone');
            $table->unsignedBigInteger('logo_attachment_id')->nullable();
            $table->unsignedSmallInteger('profile_completeness')->default(0);
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('owner_id');
        });

        Schema::create('business_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 120); // the name of a team role (see TeamRoles)
            $table->string('status', 20)->default('active'); // active | suspended | removed
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'user_id']);
            $table->index('user_id');
        });

        // Exactly one live Primary Admin per business — enforced by the database.
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX business_members_one_primary_admin ON business_members (business_id) WHERE role = 'primary_admin' AND status <> 'removed'");
        }

        // Book-level access. `book_id` gets its foreign key when the books table exists (Phase 2).
        Schema::create('book_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20); // admin | data_operator | viewer
            $table->boolean('can_view_totals')->default(false);
            $table->timestamps();

            $table->unique(['book_id', 'user_id']);
        });

        Schema::create('business_invitations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('role', 120);
            $table->json('book_ids')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_invitations');
        Schema::dropIfExists('book_members');
        Schema::dropIfExists('business_members');
        Schema::dropIfExists('businesses');
    }
};
