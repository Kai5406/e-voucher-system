<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stakeholder follow-up: leadership of a farmer group should be designated
 * from its members, not stored as detached strings on the group. Each member
 * can optionally hold one office (CHAIRPERSON / SECRETARY / TREASURER); the
 * "one farmer per role per group" rule is enforced at the request layer so
 * roles can be reassigned across members without an awkward DB swap dance.
 *
 * The existing group-level chairperson/secretary/treasurer fields are kept
 * untouched — they're useful when a leader isn't a registered member yet,
 * and the Group view shows both views side-by-side.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->string('office_role', 16)->nullable()->after('biometric_ref');
            $table->index(['group_id', 'office_role']);
        });
    }

    public function down(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->dropIndex(['group_id', 'office_role']);
            $table->dropColumn('office_role');
        });
    }
};
