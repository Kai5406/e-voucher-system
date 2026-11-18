<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A recapture an officer started in the field, on their own say-so, rather
 * than one the office allowed (2026-11-18). Both are allowed; this flag is
 * what lets the office find the first kind and look them over.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recapture_permits', function (Blueprint $table) {
            $table->boolean('self_granted')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('recapture_permits', function (Blueprint $table) {
            $table->dropColumn('self_granted');
        });
    }
};
