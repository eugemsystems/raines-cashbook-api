<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30);
            $table->string('format', 8); // pdf | xlsx | csv
            $table->json('filters')->nullable();
            $table->json('pdf_settings')->nullable();
            $table->string('status', 12)->default('pending'); // pending | done | failed
            $table->unsignedInteger('row_count')->default(0);
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'created_at']);
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 12); // entries | contacts
            // uploaded -> mapped -> validating -> ready -> importing -> done ; failed ; cancelled ; undone
            $table->string('status', 12)->default('uploaded');
            $table->string('original_name', 200);
            $table->string('file_path');
            $table->string('errors_path')->nullable();
            $table->json('headers')->nullable();
            $table->json('sample')->nullable();
            $table->json('mapping')->nullable();
            $table->json('options')->nullable();
            // ids of reference rows the import created, so undo can remove the ones nothing else uses
            $table->json('created')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('skipped_rows')->default(0);
            // The last file row fully committed: a re-run resumes after it, so a retry never double-imports.
            $table->unsignedInteger('committed_through')->default(0);
            $table->string('error', 300)->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'created_at']);
        });

        Schema::table('entries', function (Blueprint $table) {
            $table->index('import_batch_id');
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->unsignedBigInteger('import_batch_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', fn (Blueprint $t) => $t->dropColumn('import_batch_id'));
        Schema::table('entries', fn (Blueprint $t) => $t->dropIndex(['import_batch_id']));
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('report_requests');
    }
};
