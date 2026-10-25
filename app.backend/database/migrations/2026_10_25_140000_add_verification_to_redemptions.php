<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How the person collecting was proved to be who they claimed.
 *
 * Phase 3. Until now a redemption recorded *who* collected — the beneficiary
 * or a named group leader — but never how anybody knew that was true. The
 * voucher's status was the whole check, which was survivable only while every
 * code was unguessable. `MZS014-0001` tells you `MZS014-0002` exists.
 *
 * ## Why nullable
 *
 * Because redemptions already exist. Backfilling them with a method would be
 * writing down a check that nobody performed, which is worse than an empty
 * column: a false record is read as true for years.
 *
 * So null means exactly one thing — *this hand-over happened before the
 * programme required a second factor* — and every place that renders it says
 * so in those words rather than showing a blank or, worse, a tick. Nothing new
 * can be written with a null method; the service refuses it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('redemptions', function (Blueprint $table) {
            // See App\Enums\VerificationMethod.
            $table->string('verification_method', 24)->nullable()->after('collected_by_farmer_id');

            // The policy in force at the moment of the hand-over, copied in.
            //
            // Not a join to the live setting: the policy will be tightened
            // mid-season, and a row must keep saying what was asked of the
            // dealer on the day. Otherwise every historic card check starts
            // looking like a violation the moment somebody flips the switch.
            $table->string('verification_policy', 24)->nullable()->after('verification_method');

            // The ticket that backed a fingerprint claim. See
            // `verification_tickets` for what it does and does not prove.
            $table->foreignUuid('verification_ticket_id')
                ->nullable()
                ->after('verification_policy')
                ->constrained('verification_tickets')
                ->nullOnDelete();

            // The matcher's score and the finger used, as reported by the
            // device. Diagnostic, not authority: nothing compares this number
            // to a threshold on the server, because the threshold lives in the
            // SDK on the handset where the comparison happened.
            //
            // Kept because "every match at this shop scored exactly 100" is a
            // question somebody should be able to ask.
            $table->unsignedSmallInteger('verification_score')->nullable()->after('verification_ticket_id');
            $table->string('verification_finger', 16)->nullable()->after('verification_score');

            // The dealer's written reason, required for an override and
            // optional otherwise.
            $table->string('verification_note', 500)->nullable()->after('verification_finger');

            // True when a hand-over went out with no second factor at all.
            //
            // A derived flag, since the method already says OVERRIDE. It is
            // stored anyway because this is the column M&E filters and counts
            // on, and a report that matters should not depend on everybody
            // remembering which enum value was the dangerous one.
            $table->boolean('verification_overridden')->default(false)->after('verification_note');

            // A fingerprint match the handset made against a template held
            // locally, with no network — the offline 1:N search. There is no
            // ticket for these, because there was no server to issue one.
            //
            // Recorded as its own fact rather than folded into the method: it
            // is a fingerprint match, and it is weaker evidence than one the
            // server can corroborate. Both halves have to stay visible.
            $table->boolean('verification_offline')->default(false)->after('verification_overridden');

            // "Show me every hand-over that went out without a second factor"
            // is the first query M&E will run against this table.
            $table->index(['verification_overridden', 'redeemed_at'], 'redemptions_override_idx');
            $table->index('verification_method');
        });
    }

    public function down(): void
    {
        Schema::table('redemptions', function (Blueprint $table) {
            $table->dropIndex('redemptions_override_idx');
            $table->dropIndex(['verification_method']);
            $table->dropConstrainedForeignId('verification_ticket_id');
            $table->dropColumn([
                'verification_method',
                'verification_policy',
                'verification_score',
                'verification_finger',
                'verification_note',
                'verification_overridden',
                'verification_offline',
            ]);
        });
    }
};
