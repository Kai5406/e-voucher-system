<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agro-dealers: same swap as groups — drop free-text `epa`/`section`,
 * add nullable FK refs to villages + sections.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agro_dealers', function (Blueprint $table) {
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

        Schema::table('agro_dealers', function (Blueprint $table) {
            if (Schema::hasColumn('agro_dealers', 'epa')) {
                try {
                    $table->dropIndex(['district_id', 'epa']);
                } catch (Throwable) {
                }
            }
        });

        Schema::table('agro_dealers', function (Blueprint $table) {
            $table->dropColumn(['epa', 'section']);
        });
    }

    public function down(): void
    {
        Schema::table('agro_dealers', function (Blueprint $table) {
            $table->string('epa')->nullable();
            $table->string('section')->nullable();
        });

        Schema::table('agro_dealers', function (Blueprint $table) {
            $table->dropForeign(['village_id']);
            $table->dropForeign(['section_id']);
            $table->dropIndex(['village_id']);
            $table->dropIndex(['section_id']);
            $table->dropColumn(['village_id', 'section_id']);
        });
    }
};
