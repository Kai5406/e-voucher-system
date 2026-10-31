<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remote fingerprint capture ("Send to PC"), 2026-11-01.
 *
 * A handset whose scanner will not read hands the fingerprint step to a PC
 * that has a reader that does. Three tables:
 *
 *  - a STATION is one officer's PC, opened from the console. It shows a short
 *    pairing code;
 *  - a PAIRING is a handset user who typed that code. A station only takes
 *    requests from handsets paired with it;
 *  - a REQUEST is one beneficiary's fingers, asked for by the handset and
 *    answered by the PC. The templates live here only until the handset
 *    collects them, encrypted, and are then deleted. The handset pushes them
 *    with the beneficiary at its next sync, exactly as if it had read them
 *    itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remote_capture_stations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 80);
            $table->string('pair_code', 12)->nullable()->index();
            $table->timestamp('pair_code_expires_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('remote_capture_pairings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('station_id')->constrained('remote_capture_stations')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['station_id', 'user_id']);
        });

        Schema::create('remote_capture_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('station_id')->constrained('remote_capture_stations')->cascadeOnDelete();
            $table->foreignUuid('requested_by_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('completed_by_id')->nullable()->constrained('users')->nullOnDelete();
            // The handset's own id for the beneficiary, so a retry of the same
            // request is recognised rather than queued twice.
            $table->string('client_reference', 64);
            $table->string('full_name', 255);
            $table->string('national_id', 32);
            // The handset's portrait, so the PC officer can check the face.
            // Encrypted, and deleted with the templates.
            $table->longText('photo')->nullable();
            $table->json('fingers');
            $table->longText('templates')->nullable();
            $table->string('status', 16)->default('PENDING')->index();
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->timestamps();
            $table->index(['station_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remote_capture_requests');
        Schema::dropIfExists('remote_capture_pairings');
        Schema::dropIfExists('remote_capture_stations');
    }
};
