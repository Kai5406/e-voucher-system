<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Evidence that a counter actually fetched one beneficiary's fingerprint
 * template, moments before claiming a match against it.
 *
 * ## The problem this solves
 *
 * The fingerprint comparison happens on the handset, because the matcher is
 * part of the scanner's SDK and a rural counter cannot depend on a signal for
 * the thing it does all day. That means the server **cannot re-run the match**
 * and cannot, by itself, know whether a "fingerprint verified" claim in a
 * redemption request is true.
 *
 * Left there, `verification_method=FINGERPRINT` would be a checkbox — the
 * strongest-looking value in the system and the easiest one to type.
 *
 * ## What a ticket does prove
 *
 * `POST verify/identity` issues one row here every time it serves a template.
 * A fingerprint redemption must quote that row, and the server checks that:
 *
 *  - it exists, has not expired, and has not already been spent;
 *  - the user spending it is the user it was issued to;
 *  - the beneficiary it names is the person collecting.
 *
 * So the claim is anchored to a real, audited server event: *this* counter
 * asked for *this* person's template minutes ago, at a traceable time, from a
 * traceable address. A dealer cannot sit at a desk and mark hand-overs as
 * fingerprint-verified without first pulling each beneficiary's template, one
 * per hand-over, leaving a trail of exactly that shape.
 *
 * ## What a ticket does not prove
 *
 * That the finger matched. Only the device knows that, and the device is
 * telling us. This is a chain of accountability, not cryptographic proof, and
 * it is written down plainly here so nobody later mistakes it for one. It is
 * the same standard the rest of the counter runs on — a dealer confirming an
 * ID card is also telling us — with the difference that a ticket cannot be
 * produced retrospectively or in bulk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Who the template was served for. The redemption check compares
            // this against the person collecting, so a ticket for one
            // beneficiary cannot be spent on another's voucher.
            $table->foreignUuid('farmer_id')->constrained('farmers')->cascadeOnDelete();

            // Which finger was asked for, when one was. Null means the whole
            // enrolled set was served.
            $table->string('finger', 16)->nullable();

            // How many templates went out under this ticket. Part of the
            // record of what left the server, kept here as well as in the
            // audit log because this row is the one a redemption points at.
            $table->unsignedSmallInteger('templates_served')->default(0);

            // The user the ticket was issued to. Only they can spend it: a
            // ticket is not a bearer token that one account can fetch and
            // another can use.
            $table->foreignUuid('issued_to_id')->nullable()->constrained('users')->nullOnDelete();

            // Where the request came from, denormalised. An investigator
            // reading this a year later should not need to join the audit log
            // to see that a ticket was issued in one district and spent in
            // another.
            $table->string('issued_ip', 45)->nullable();

            $table->timestamp('issued_at');

            // Short-lived on purpose. A ticket is meant to cover the minute
            // between "show me who this is" and "they collected". An hour-old
            // ticket is not evidence of anybody standing at a counter.
            $table->timestamp('expires_at')->index();

            // Single use. Set the moment it is spent, inside the same
            // transaction as the redemption rows, so two requests cannot both
            // spend it.
            $table->timestamp('used_at')->nullable();
            $table->foreignUuid('used_for_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();

            $table->timestamps();

            // "Does this counter have a live ticket for this person" is the
            // only question asked of this table at speed.
            $table->index(['farmer_id', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_tickets');
    }
};
