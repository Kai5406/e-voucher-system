<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a finger was taken, and how the person was known to be the right one.
 *
 * The fingerprint desk (2026-10-31) moves capture off the handset for the
 * sites where the phone's scanner will not read. A finger taken at a PC by a
 * second officer, minutes after the handset saw the beneficiary, needs a link
 * back to that person: either the desk officer compared the face against the
 * portrait the handset took (PHOTO), or typed the National ID off the card and
 * it matched (NATIONAL_ID). Both nullable: every earlier row came from a
 * handset, and the handset is the person's own capture.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farmer_fingerprints', function (Blueprint $table) {
            $table->string('captured_via', 16)->nullable()->after('captured_by_id');
            $table->string('identity_check', 16)->nullable()->after('captured_via');
        });
    }

    public function down(): void
    {
        Schema::table('farmer_fingerprints', function (Blueprint $table) {
            $table->dropColumn(['captured_via', 'identity_check']);
        });
    }
};
