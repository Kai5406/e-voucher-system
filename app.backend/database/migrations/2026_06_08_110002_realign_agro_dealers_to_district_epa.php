<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mirror of the groups realignment: dealers sit at District + EPA only.
 * Individual customers (farmers) carry the granular chain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agro_dealers', function (Blueprint $table) {
            $table->dropForeign(['village_id']);
            $table->dropForeign(['section_id']);
            $table->dropIndex(['village_id']);
            $table->dropIndex(['section_id']);
            $table->dropColumn(['village_id', 'section_id']);
        });

        Schema::table('agro_dealers', function (Blueprint $table) {
            $table->uuid('epa_id')->nullable()->after('district_id');
            $table->foreign('epa_id')
                ->references('id')->on('extension_planning_areas')
                ->cascadeOnUpdate()->nullOnDelete();
            $table->index('epa_id');
        });
    }

    public function down(): void
    {
        Schema::table('agro_dealers', function (Blueprint $table) {
            $table->dropForeign(['epa_id']);
            $table->dropIndex(['epa_id']);
            $table->dropColumn('epa_id');
        });

        Schema::table('agro_dealers', function (Blueprint $table) {
            $table->uuid('village_id')->nullable()->after('district_id');
            $table->uuid('section_id')->nullable()->after('village_id');
            $table->foreign('village_id')->references('id')->on('villages')->cascadeOnUpdate()->nullOnDelete();
            $table->foreign('section_id')->references('id')->on('sections')->cascadeOnUpdate()->nullOnDelete();
            $table->index('village_id');
            $table->index('section_id');
        });
    }
};
