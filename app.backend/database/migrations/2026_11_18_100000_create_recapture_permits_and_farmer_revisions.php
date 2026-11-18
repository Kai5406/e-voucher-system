<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Controlled recapture (2026-11-18).
 *
 * Mistakes in the field were being fixed by deleting the farmer on the web,
 * which the phone then refused to verify again and which left the PMU line
 * stuck. Now somebody allowed to grants a one-time permit for named parts of
 * one record (details, photo, fingerprints); the phone or the desk redoes
 * them on the same farmer; and every change is kept as a revision.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recapture_permits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained('farmers')->cascadeOnDelete();
            // Which parts may be redone: DETAILS, PHOTO, FINGERPRINTS.
            $table->json('scope');
            // Which of them have been redone so far.
            $table->json('done')->nullable();
            $table->text('reason');
            $table->foreignUuid('granted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('granted_at');
            $table->timestamp('expires_at');
            // Set when every part in scope is redone, or on revoke.
            $table->timestamp('closed_at')->nullable();
            $table->foreignUuid('closed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('close_reason', 16)->nullable();
            $table->timestamps();

            $table->index(['farmer_id', 'closed_at']);
        });

        Schema::create('farmer_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained('farmers')->cascadeOnDelete();
            $table->foreignUuid('recapture_permit_id')->nullable()->constrained('recapture_permits')->nullOnDelete();
            // DETAILS, PHOTO or FINGERPRINTS.
            $table->string('part', 16);
            // HANDSET, DESK, WEB.
            $table->string('source', 16);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('device', 120)->nullable();
            // {field: [old, new]} for details; metadata only for a photo or
            // fingers, never an image or a template.
            $table->json('changes');
            $table->timestamp('created_at');

            $table->index(['farmer_id', 'created_at']);
        });

        Schema::table('farmers', function (Blueprint $table) {
            $table->timestamp('recaptured_at')->nullable();
            $table->unsignedSmallInteger('recapture_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->dropColumn(['recaptured_at', 'recapture_count']);
        });
        Schema::dropIfExists('farmer_revisions');
        Schema::dropIfExists('recapture_permits');
    }
};
