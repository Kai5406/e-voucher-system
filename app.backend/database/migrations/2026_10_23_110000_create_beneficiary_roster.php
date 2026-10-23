<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The beneficiary roster — PMU's official list, held EXACTLY as supplied.
 *
 * This is a staging table, not a farmer table. Two different jobs:
 *
 *  1. It is the evidence. The source columns (`source_*`) are never edited,
 *     ever, so that months later anyone can see what PMU actually sent and
 *     what enrolment changed. The known-bad values live here on purpose:
 *     blank national IDs, 7- and 9-character IDs, "MISSING", "LOST", "-",
 *     65 IDs that repeat across people, 1,166 repeated names.
 *
 *  2. It is the target of the marry-up. Field enrolment captures a farmer
 *     properly (scanned ID + fingerprint), then binds that farmer to one
 *     roster row. `farmer_id` IS that binding, and it is unique — one roster
 *     row may be claimed by at most one farmer, and the DB enforces it.
 *
 * Nothing here is an entitlement. A row being present does not issue a
 * voucher; a bound, validated farmer does. An unmatched row stays UNMATCHED
 * (the default) and the programme decides what to do about it later.
 *
 * Analysed from SAPP_II_Supported_EPAs.xlsx (2026-10-23): 22,999 rows,
 * 2 districts, 5 EPAs, 55 sections, 109 FOs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beneficiary_roster', function (Blueprint $table) {
            $table->uuid('id')->primary();

            /* ── Which file this row came from ─────────────────────────── */
            $table->string('source_file', 180);
            $table->string('source_sheet', 80);
            // 1-based row number in that sheet, so a data query can be read
            // back against the spreadsheet by a human.
            $table->unsignedInteger('source_row');

            /* ── The ten columns, verbatim. Never updated. ─────────────── */
            $table->string('source_district', 120)->nullable();
            $table->string('source_add', 120)->nullable();
            $table->string('source_epa', 120)->nullable();
            $table->string('source_section', 120)->nullable();
            $table->string('source_fo_code', 40)->nullable();
            $table->string('source_fo_name', 180)->nullable();
            $table->string('source_serial', 60)->nullable();
            $table->string('source_name', 180)->nullable();
            $table->string('source_gender', 40)->nullable();
            $table->string('source_national_id', 60)->nullable();

            /* ── Normalised for searching. Derived, rebuildable. ───────── */
            // Upper-cased, punctuation and double spaces removed. This is
            // what the registration app searches on, NOT source_name.
            $table->string('search_name', 180)->nullable();
            // Upper-cased and stripped of non-alphanumerics; null when the
            // source value cannot be a national ID at all ("MISSING", "-").
            $table->string('search_national_id', 60)->nullable();
            // Whether that ID is the right shape (8 alphanumerics). 95.3% are.
            $table->boolean('national_id_well_formed')->default(false);
            $table->string('gender', 8)->nullable(); // M | F | null when junk

            /* ── Resolved reference data ───────────────────────────────── */
            // Null means the spelling in the file matched nothing. Resolution
            // is case-insensitive and goes through a small alias map, which
            // is how all 55 section spellings in the first file resolve.
            $table->foreignUuid('district_id')->nullable()->constrained('districts')->nullOnDelete();
            $table->foreignUuid('epa_id')->nullable()->constrained('extension_planning_areas')->nullOnDelete();
            $table->foreignUuid('section_id')->nullable()->constrained('sections')->nullOnDelete();

            /* ── The marry-up ──────────────────────────────────────────── */
            // One farmer claims at most one roster row, and one roster row is
            // claimed by at most one farmer. Unique, not just indexed.
            $table->foreignUuid('farmer_id')->nullable()->unique()
                ->constrained('farmers')->nullOnDelete();
            $table->string('match_state', 16)->default('UNMATCHED');
            // How the binding happened, for the data-cleaning report:
            // NATIONAL_ID | NAME | MANUAL | null
            $table->string('match_method', 16)->nullable();
            $table->text('match_note')->nullable();
            $table->timestamp('matched_at')->nullable();
            $table->foreignUuid('matched_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // Re-importing the same file must update rows, not double them.
            $table->unique(['source_file', 'source_sheet', 'source_row'], 'roster_source_row_unique');

            // The app's own lookup: an enumerator is always inside one FO.
            $table->index(['source_fo_code', 'search_name'], 'roster_fo_name_index');
            $table->index('search_national_id');
            $table->index(['district_id', 'epa_id', 'section_id']);
            $table->index('match_state');
            $table->index('source_serial');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficiary_roster');
    }
};
