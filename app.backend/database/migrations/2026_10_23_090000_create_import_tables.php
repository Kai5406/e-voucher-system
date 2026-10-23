<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The import pipeline: one `import_batches` row per uploaded file, one
 * `import_batch_errors` row per rejected or warned source row. Errors are
 * append-only.
 *
 * Ported from the FISP 2026/27 redemption system (`core/app.backend`,
 * migration 2026_09_16_200100), which has run this shape against real
 * Ministry spreadsheets. `jsonb` became `json` because the test suite runs on
 * SQLite; Postgres treats `json` as a first-class type either way.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type', 32)->index();
            $table->string('source_disk', 32)->default('local');
            $table->string('source_path', 255);
            $table->string('original_name', 255);
            $table->string('format_detected', 32)->nullable();
            $table->string('mode', 16)->default('dry_run');
            $table->json('scope')->nullable();
            $table->json('options')->nullable();
            $table->string('status', 32)->default('queued')->index();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('warning_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->string('error_report_path', 255)->nullable();
            $table->json('summary')->nullable();
            $table->text('failure_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignUuid('uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('import_batch_errors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->string('sheet', 64)->nullable();
            $table->unsignedInteger('row_number');
            $table->string('key_value', 64)->nullable();
            $table->string('error_type', 40)->index();
            $table->string('severity', 16)->default('error')->index();
            $table->string('message', 500);
            $table->json('row_data')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['import_batch_id', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batch_errors');
        Schema::dropIfExists('import_batches');
    }
};
