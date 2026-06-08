<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the farmer-level biometric reference. Stakeholder asked for biometrics
 * across identity-bearing rows; capture hardware/service is still TBD, so
 * this is a nullable opaque string that holds whatever identifier the chosen
 * vendor returns (template id, fingerprint hash, etc.).
 *
 * The existing `thumb_ref` column is kept untouched — it predates this
 * decision and will be reconciled when the actual biometric pipeline lands.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->string('biometric_ref')->nullable()->after('thumb_ref');
        });
    }

    public function down(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->dropColumn('biometric_ref');
        });
    }
};
