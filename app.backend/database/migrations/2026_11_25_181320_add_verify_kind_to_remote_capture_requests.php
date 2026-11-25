<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Send to PC" for the dealer's counter (2026-11-25).
 *
 * The field app's requests ask a PC to TAKE fingerprints (CAPTURE). A dealer's
 * phone whose scanner has failed asks a PC to CHECK one (VERIFY): the PC
 * matches the person collecting against their own enrolment, and the ticket
 * that check earns is handed to the phone user so the hand-over can quote it.
 *
 * Additive only: every existing row is a CAPTURE.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remote_capture_requests', function (Blueprint $table) {
            $table->string('kind', 16)->default('CAPTURE')->after('station_id');
            // Who must be checked: the beneficiary, or the group leader
            // collecting for them.
            $table->foreignUuid('farmer_id')->nullable()->after('kind')->constrained('farmers')->nullOnDelete();
            $table->string('voucher_code', 40)->nullable()->after('farmer_id');
            // The PC's answer. The ticket is the server's own record of the
            // templates it served; the score and finger are what the PC read.
            $table->foreignUuid('verification_ticket_id')->nullable()->after('templates')->constrained('verification_tickets')->nullOnDelete();
            $table->unsignedSmallInteger('verification_score')->nullable()->after('verification_ticket_id');
            $table->string('verification_finger', 8)->nullable()->after('verification_score');
            $table->index(['station_id', 'kind', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('remote_capture_requests', function (Blueprint $table) {
            $table->dropIndex(['station_id', 'kind', 'status']);
            $table->dropConstrainedForeignId('verification_ticket_id');
            $table->dropColumn(['verification_score', 'verification_finger', 'voucher_code', 'kind']);
            $table->dropConstrainedForeignId('farmer_id');
        });
    }
};
