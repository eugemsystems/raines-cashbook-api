<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One ZIMRA fiscal device per business: its registration, its keys and where its fiscal day stands.
        Schema::create('zimra_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('environment', 12)->default('test'); // test | production | simulator
            $table->unsignedInteger('device_id')->nullable();
            $table->string('serial_no', 20)->nullable();
            $table->string('model_name', 100)->nullable();
            $table->string('model_version', 50)->nullable();
            $table->text('activation_key')->nullable(); // encrypted; cleared once the device is registered
            $table->text('private_key')->nullable(); // encrypted
            $table->text('certificate')->nullable();
            $table->timestamp('certificate_valid_till')->nullable();
            $table->string('status', 12)->default('unregistered'); // unregistered | registered
            $table->string('mode', 8)->default('off'); // off | auto | manual
            $table->json('config')->nullable(); // what ZIMRA told us: taxpayer, branch, taxes, day length
            $table->string('qr_url', 100)->nullable();
            $table->timestamp('config_synced_at')->nullable();
            $table->string('default_hs_code', 8)->nullable();
            $table->boolean('auto_close_day')->default(true);
            $table->string('close_time', 5)->default('23:00'); // business local time
            $table->unsignedInteger('fiscal_day_no')->nullable();
            $table->string('fiscal_day_status', 24)->default('FiscalDayClosed');
            $table->timestamp('fiscal_day_opened_at')->nullable();
            $table->string('fiscal_day_date', 10)->nullable(); // the local date the day was opened, YYYY-MM-DD
            $table->unsignedInteger('receipt_counter')->default(0); // last receipt number inside the open day
            $table->unsignedInteger('last_global_no')->default(0);
            $table->string('last_hash', 60)->nullable(); // of the last receipt of the open day, for the chain
            $table->json('day_counters')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('zimra_receipts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_document_id')->constrained('sales_documents')->cascadeOnDelete();
            $table->string('type', 12); // invoice | credit_note
            $table->unsignedInteger('fiscal_day_no');
            $table->unsignedInteger('receipt_counter');
            $table->unsignedInteger('receipt_global_no');
            $table->string('receipt_date', 19); // local time as sent, YYYY-MM-DDTHH:MM:SS
            $table->string('currency', 3);
            $table->bigInteger('total_minor');
            $table->json('payload'); // the receipt exactly as it was signed and sent
            $table->string('hash', 60);
            $table->text('signature');
            $table->string('verification_code', 16);
            $table->text('qr_data');
            $table->string('status', 10)->default('pending'); // pending | submitted | rejected
            $table->unsignedBigInteger('fdms_receipt_id')->nullable();
            $table->json('validation_errors')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'receipt_global_no']);
            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zimra_receipts');
        Schema::dropIfExists('zimra_devices');
    }
};
