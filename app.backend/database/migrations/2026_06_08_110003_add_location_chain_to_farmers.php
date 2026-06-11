<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Farmers now carry their own location chain, mirroring FISP's Beneficiary
 * model: village, GVH and TA on the customary side, section on the
 * agricultural extension side. EPA is derived via section so we don't
 * store it on the farmer (single source of truth).
 *
 * All FKs nullable + nullOnDelete: a farmer's record outlives any
 * upstream reference data change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->uuid('ta_id')->nullable()->after('group_id');
            $table->uuid('gvh_id')->nullable()->after('ta_id');
            $table->uuid('village_id')->nullable()->after('gvh_id');
            $table->uuid('section_id')->nullable()->after('village_id');

            $table->foreign('ta_id')
                ->references('id')->on('traditional_authorities')
                ->cascadeOnUpdate()->nullOnDelete();
            $table->foreign('gvh_id')
                ->references('id')->on('group_village_heads')
                ->cascadeOnUpdate()->nullOnDelete();
            $table->foreign('village_id')
                ->references('id')->on('villages')
                ->cascadeOnUpdate()->nullOnDelete();
            $table->foreign('section_id')
                ->references('id')->on('sections')
                ->cascadeOnUpdate()->nullOnDelete();

            $table->index('ta_id');
            $table->index('gvh_id');
            $table->index('village_id');
            $table->index('section_id');
        });
    }

    public function down(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->dropForeign(['ta_id']);
            $table->dropForeign(['gvh_id']);
            $table->dropForeign(['village_id']);
            $table->dropForeign(['section_id']);
            $table->dropIndex(['ta_id']);
            $table->dropIndex(['gvh_id']);
            $table->dropIndex(['village_id']);
            $table->dropIndex(['section_id']);
            $table->dropColumn(['ta_id', 'gvh_id', 'village_id', 'section_id']);
        });
    }
};
