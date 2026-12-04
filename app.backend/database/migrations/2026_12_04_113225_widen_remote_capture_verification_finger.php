<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The PC's answer to a "check on PC" request could not be saved (2026-12-04).
 *
 * `verification_finger` was made 8 characters wide, but a finger is stored by
 * its FingerPosition name — LEFT_THUMB is 10, RIGHT_MIDDLE 12 — so every
 * completed check failed with a 500 and the dealer never got the ticket.
 * Every other finger column in the schema is 16; this one now matches.
 * Widening keeps every existing value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remote_capture_requests', function (Blueprint $table) {
            $table->string('verification_finger', 16)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('remote_capture_requests', function (Blueprint $table) {
            $table->string('verification_finger', 8)->nullable()->change();
        });
    }
};
