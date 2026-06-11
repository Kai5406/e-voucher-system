<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Re-shape the districts table to fit the FISP hierarchy:
 *  - districts now link to a region (nullable until seeded)
 *  - vote_code is no longer unique (Lilongwe East/West share 911, Dowa
 *    East/West share 907, Mzimba North/South share 915 — the agricultural
 *    splits roll up to one Ministry of Finance vote line)
 *  - widen `code` to accept the FISP 3-letter codes (BLK, LLE, LLW, DAE,
 *    DAW, MZN, MZS) — existing column is 8 chars, already wide enough,
 *    so no DDL on that column.
 *
 * The seeder (AdminUnitsSeeder) refills the table after this runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('districts', function (Blueprint $table) {
            $table->uuid('region_id')->nullable()->after('id');
            $table->foreign('region_id')
                ->references('id')->on('regions')
                ->cascadeOnUpdate()->nullOnDelete();
            $table->index('region_id');
        });

        // Drop the unique constraint on vote_code — agricultural districts
        // can share a parent vote code. Keep it indexed for reporting joins.
        Schema::table('districts', function (Blueprint $table) {
            $table->dropUnique(['vote_code']);
        });
        Schema::table('districts', function (Blueprint $table) {
            $table->index('vote_code');
        });
    }

    public function down(): void
    {
        Schema::table('districts', function (Blueprint $table) {
            $table->dropIndex(['vote_code']);
        });
        Schema::table('districts', function (Blueprint $table) {
            $table->unique('vote_code');
        });

        Schema::table('districts', function (Blueprint $table) {
            $table->dropForeign(['region_id']);
            $table->dropIndex(['region_id']);
            $table->dropColumn('region_id');
        });
    }
};
