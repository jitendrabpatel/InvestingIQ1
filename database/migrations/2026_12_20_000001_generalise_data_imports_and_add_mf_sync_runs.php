<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_imports', function (Blueprint $table) {
            $table->id();
            $table->string('dataset', 30);
            $table->string('original_filename');
            $table->string('file_path');
            $table->string('status', 30)->default('uploading')->index();
            $table->string('resume_status', 30)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->unsignedBigInteger('file_last_modified');
            $table->string('file_sha256', 64)->nullable();
            $table->unsignedInteger('chunk_bytes');
            $table->unsignedInteger('total_chunks');
            $table->unsignedInteger('uploaded_chunks')->default(0);
            $table->unsignedBigInteger('byte_offset')->default(0);
            $table->json('headers')->nullable();
            $table->unsignedBigInteger('total_rows')->nullable();
            $table->unsignedBigInteger('processed_rows')->default(0);
            $table->unsignedBigInteger('imported_rows')->default(0);
            $table->unsignedBigInteger('updated_rows')->default(0);
            $table->unsignedBigInteger('duplicate_rows')->default(0);
            $table->unsignedBigInteger('failed_rows')->default(0);
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->unsignedSmallInteger('retry_count')->default(0);
            $table->json('events')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();
        });

        Schema::create('data_import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_import_id')->constrained('data_imports')->cascadeOnDelete();
            $table->unsignedBigInteger('row_number');
            $table->string('reason', 500);
            $table->json('cells');
            $table->unique(['data_import_id', 'row_number']);
        });

        Schema::create('mf_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 30)->index();
            $table->string('trigger', 20)->default('manual');
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('error')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mf_sync_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mf_sync_run_id')->constrained('mf_sync_runs')->cascadeOnDelete();
            $table->unsignedInteger('scheme_code');
            $table->string('scheme_name');
            $table->string('category', 100)->nullable();
            $table->string('amc', 150)->nullable();
            $table->boolean('is_discovery')->default(false);
            $table->string('status', 10)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->unsignedInteger('rows')->default(0);
            $table->string('month_label', 20)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->unique(['mf_sync_run_id', 'scheme_code']);
            $table->index(['mf_sync_run_id', 'status', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mf_sync_items');
        Schema::dropIfExists('mf_sync_runs');
        Schema::dropIfExists('data_import_errors');
        Schema::dropIfExists('data_imports');
    }
};
