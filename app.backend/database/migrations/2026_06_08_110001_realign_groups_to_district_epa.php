<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 put `village_id` + `section_id` on groups. The right shape (per
 * FISP's FarmerGroup model) is for groups to sit at the **District + EPA**
 * level only — the granular customary chain (TA → GVH → Village) and the
 * agricultural leaf (Section) live on the individual farmer, where
 * registration captures them. This migration realigns groups accordingly.
 *
 * Nullable + nullOnDelete kept on the new `epa_id` FK so reference data
 * churn upstream doesn't drag groups down with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropForeign(['village_id']);
            $table->dropForeign(['section_id']);
            $table->dropIndex(['village_id']);
            $table->dropIndex(['section_id']);
            $table->dropColumn(['village_id', 'section_id']);
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->uuid('epa_id')->nullable()->after('district_id');
            $table->foreign('epa_id')
                ->references('id')->on('extension_planning_areas')
                ->cascadeOnUpdate()->nullOnDelete();
            $table->index('epa_id');
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropForeign(['epa_id']);
            $table->dropIndex(['epa_id']);
            $table->dropColumn('epa_id');
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->uuid('village_id')->nullable()->after('district_id');
            $table->uuid('section_id')->nullable()->after('village_id');
            $table->foreign('village_id')->references('id')->on('villages')->cascadeOnUpdate()->nullOnDelete();
            $table->foreign('section_id')->references('id')->on('sections')->cascadeOnUpdate()->nullOnDelete();
            $table->index('village_id');
            $table->index('section_id');
        });
    }
};
