<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Stakeholder swap: disability taxonomy changes from a severity scale
 * (NONE / MILD / MODERATE / SEVERE) to a disability type
 * (NONE / PHYSICAL / VISUAL / HEARING). The two scales aren't directly
 * comparable, so historical severity-coded rows fold back to NONE — officers
 * can re-classify in the UI now that the type list is meaningful.
 *
 * The column itself stays a free string (still 16-char varchar), so no DDL
 * change is required; validation rules at the request layer become the
 * canonical source of truth for accepted values.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('farmers')
            ->whereIn('disability_status', ['MILD', 'MODERATE', 'SEVERE'])
            ->update(['disability_status' => 'NONE']);
    }

    public function down(): void
    {
        // One-way change: severity classification was never reliably captured
        // for the values we're about to introduce, so we can't restore them.
    }
};
