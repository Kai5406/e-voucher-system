<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A photograph of the beneficiary, to back up the fingerprint.
 *
 * PMU asked for it in October 2026. The reasoning is the honest one: a finger
 * is the proof, and the picture is what lets a human being settle the cases
 * the matcher cannot — a worn fingertip, a disputed hand-over, an audit six
 * months later with nobody left who was there.
 *
 * **The image itself is not in this table, and not in this database.** Only
 * the path is. Two reasons, and both are about the same thing:
 *
 *  1. A row of beneficiary data gets selected, exported, logged and copied
 *     into a spreadsheet. A face embedded in it travels everywhere the row
 *     travels, including into places nobody audited.
 *  2. `pg_dump` of a table with fifty thousand portraits in it is not a
 *     backup anybody will test, and an untested backup is not a backup.
 *
 * So the file lives on the `local` disk — `storage/app/private`, never
 * `public` — and is served only through a route that checks a permission.
 * See `FarmerPhotoController`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            // Relative to the `local` disk. Not a URL and not an absolute
            // path: both would break the first time the storage directory
            // moves, and one of them would leak the server's layout.
            $table->string('photo_path')->nullable();

            // When the shutter actually fired, which on an offline handset is
            // days before the server hears about it. The same reasoning as
            // `farmer_fingerprints.captured_at`.
            $table->timestamp('photo_captured_at')->nullable();

            // Bytes, and the SHA-256 of the file. Together they are how a
            // damaged or swapped image is noticed at all: without them a
            // truncated upload is just a photograph that will not open, found
            // by whoever needed it most.
            $table->unsignedInteger('photo_bytes')->nullable();
            $table->string('photo_sha256', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->dropColumn([
                'photo_path',
                'photo_captured_at',
                'photo_bytes',
                'photo_sha256',
            ]);
        });
    }
};
