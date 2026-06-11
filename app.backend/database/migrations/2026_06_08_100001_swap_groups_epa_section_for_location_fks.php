<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Groups: replace the free-text `epa` + `section` columns with FK refs to
 * the admin-units cluster (villages + sections). FKs are nullable +
 * nullOnDelete so a group survives even if upstream reference data churns
 * — the farmer/group is precious, the admin unit is reference.
 *
 * Pre-condition: no operational data depends on the old strings yet
 * (we're pre-production). The columns are dropped outright.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->uuid('village_id')->nullable()->after('district_id');
            $table->uuid('section_id')->nullable()->after('village_id');

            $table->foreign('village_id')
                ->references('id')->on('villages')
                ->cascadeOnUpdate()->nullOnDelete();
            $table->foreign('section_id')
                ->references('id')->on('sections')
                ->cascadeOnUpdate()->nullOnDelete();

            $table->index('village_id');
            $table->index('section_id');
        });

        // Drop the legacy index on (district_id, epa) before dropping epa.
        Schema::table('groups', function (Blueprint $table) {
            if (Schema::hasColumn('groups', 'epa')) {
                try {
                    $table->dropIndex(['district_id', 'epa']);
                } catch (Throwable) {
                    // Index may not exist on all driver dumps — ignore.
                }
            }
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn(['epa', 'section']);
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->string('epa')->nullable();
            $table->string('section')->nullable();
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->dropForeign(['village_id']);
            $table->dropForeign(['section_id']);
            $table->dropIndex(['village_id']);
            $table->dropIndex(['section_id']);
            $table->dropColumn(['village_id', 'section_id']);
        });
    }
};
