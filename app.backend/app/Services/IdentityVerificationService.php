<?php

namespace App\Services;

use App\Enums\FingerPosition;
use App\Models\AuditEvent;
use App\Models\Farmer;
use App\Models\FarmerFingerprint;
use App\Models\User;
use App\Models\VerificationTicket;
use App\Rules\NationalId;
use Illuminate\Support\Collection;

/**
 * Serve one beneficiary's fingerprint template so a device can verify the
 * person standing in front of it.
 *
 * ## Why this is a separate service with its own permission
 *
 * This is the only code in the system that hands a biometric template back
 * out. Everything else — the enrolment API, the resources, the console — is
 * careful never to. So the rules live in one place where they can be read in
 * one sitting, rather than spread across a controller.
 *
 * ## One person, claimed by national ID
 *
 * The caller must already know who they are asking about. There is no search,
 * no partial match, no list. An exact, normalised national ID or nothing.
 *
 * That is not an arbitrary restriction, it is the difference between the two
 * things a fingerprint can do:
 *
 * - **Verification (1:1)** — "is this the person they claim to be?" One
 *   comparison, one template, and the error rate stays where the matcher put
 *   it.
 * - **Identification (1:N)** — "who is this?" Every comparison carries a
 *   small chance of being wrong, and searching N people multiplies it by N. At
 *   a 1-in-100,000 false accept rate, searching a 1,700-member FO is roughly a
 *   1-in-60 chance of matching the wrong person. Across a district it is a
 *   certainty.
 *
 * Road Traffic, banks and SIM registration all ask for your number first for
 * exactly this reason. So does this.
 *
 * The handset keeps a 1:N search of its own fingerprints for the beneficiary
 * who arrives with no card, and that search stays inside one FO and refuses to
 * answer when two people match.
 *
 * ## Every fetch also issues a ticket
 *
 * Serving a template is the start of a hand-over, not an idle read. So every
 * fetch that actually returns one writes a [VerificationTicket]: a short-lived
 * record that *this* user asked for *this* beneficiary's template at *this*
 * time. A redemption claiming a fingerprint match has to quote it.
 *
 * That is what stops `verification_method=FINGERPRINT` being a checkbox. The
 * match itself happens on the device and the server cannot re-run it, but a
 * dealer cannot mark hand-overs as fingerprint-verified from a desk without
 * first pulling each beneficiary's template one at a time, leaving a trail of
 * exactly that shape. See [RedemptionVerificationService].
 *
 * ## Every single fetch is audited
 *
 * A template leaving the server is an event, not a read. Who asked, about
 * whom, which finger, and whether it was there — all recorded, with the
 * template itself never in the payload.
 */
class IdentityVerificationService
{
    /**
     * The templates for one claimed beneficiary, or null if nobody holds that
     * national ID.
     *
     * @return array{
     *     farmer: Farmer,
     *     fingerprints: Collection<int, FarmerFingerprint>,
     *     ticket: ?VerificationTicket
     * }|null
     */
    public function forClaimedIdentity(
        string $nationalId,
        ?FingerPosition $finger = null,
        ?User $actor = null,
    ): ?array {
        $normalised = NationalId::normalise($nationalId);

        // An ID that is not even the right shape is refused before it reaches
        // the database. There is nothing to look up, and a malformed claim is
        // worth recording as an attempt.
        if (! is_string($normalised) || ! NationalId::matches($normalised)) {
            $this->audit($actor, null, $finger, 0, 'malformed_national_id', $nationalId);

            return null;
        }

        $farmer = Farmer::query()
            ->where('national_id', $normalised)
            ->with(['group:id,name,group_code', 'village:id,name'])
            ->first();

        if ($farmer === null) {
            $this->audit($actor, null, $finger, 0, 'no_such_beneficiary', $normalised);

            return null;
        }

        return $this->serve($farmer, $finger, $actor, $normalised);
    }

    /**
     * The same thing, for a beneficiary the caller has already been given.
     *
     * A redemption counter is the case this exists for. The voucher names its
     * beneficiary, so by the time a finger goes on the pad the server has
     * already said who this is; asking the dealer to also type a national ID
     * would add a step without adding proof, and shipping national IDs in the
     * voucher lookup so the browser could quote them back would spread them
     * across every lookup for no gain.
     *
     * Still 1:1. One person, named exactly, no search, and the ticket is bound
     * to that one beneficiary exactly as above.
     *
     * @return array{
     *     farmer: Farmer,
     *     fingerprints: Collection<int, FarmerFingerprint>,
     *     ticket: ?VerificationTicket
     * }|null
     */
    public function forKnownBeneficiary(
        string $farmerId,
        ?FingerPosition $finger = null,
        ?User $actor = null,
    ): ?array {
        $farmer = Farmer::query()
            ->whereKey($farmerId)
            ->with(['group:id,name,group_code', 'village:id,name'])
            ->first();

        if ($farmer === null) {
            $this->audit($actor, null, $finger, 0, 'no_such_beneficiary', $farmerId);

            return null;
        }

        return $this->serve($farmer, $finger, $actor, (string) ($farmer->national_id ?? $farmerId));
    }

    /**
     * Everything after "which beneficiary": the templates, the audit row and
     * the ticket.
     *
     * Shared so the two ways of naming a person cannot drift into two
     * different sets of rules about what leaves the server.
     *
     * @return array{
     *     farmer: Farmer,
     *     fingerprints: Collection<int, FarmerFingerprint>,
     *     ticket: ?VerificationTicket
     * }
     */
    private function serve(
        Farmer $farmer,
        ?FingerPosition $finger,
        ?User $actor,
        string $claimedId,
    ): array {
        $normalised = $claimedId;

        $query = $farmer->fingerprints()->getQuery();

        if ($finger !== null) {
            // Asked for one finger: send that one only. A counter verifying a
            // right thumb has no use for the other nine, and every template
            // that leaves here is a template on somebody's handset.
            $query->where('finger', $finger->value);
        }

        $fingerprints = $query->orderBy('finger')->get();

        $this->audit(
            $actor,
            $farmer,
            $finger,
            $fingerprints->count(),
            $fingerprints->isEmpty() ? 'no_fingerprints_on_file' : 'served',
            $normalised,
        );

        // A ticket only where a template actually went out. A lookup that
        // found nobody enrolled proved nothing about anybody, and issuing a
        // ticket for it would hand the counter a token to claim a fingerprint
        // match against a person who has never scanned one.
        $ticket = $fingerprints->isEmpty() ? null : $this->issueTicket($farmer, $finger, $fingerprints->count(), $actor);

        return ['farmer' => $farmer, 'fingerprints' => $fingerprints, 'ticket' => $ticket];
    }

    /**
     * Open a short-lived record that this counter fetched this person's
     * template.
     *
     * Short-lived on purpose: it is meant to cover the minute between "show me
     * who this is" and "they collected". The lifetime is configuration rather
     * than a constant because a slow queue in the field is a real thing, but
     * it is not a session and must never be lengthened into one.
     */
    private function issueTicket(
        Farmer $farmer,
        ?FingerPosition $finger,
        int $served,
        ?User $actor,
    ): VerificationTicket {
        $minutes = max(1, (int) config('redemptions.verification_ticket_minutes', 15));

        return VerificationTicket::create([
            'farmer_id' => $farmer->getKey(),
            'finger' => $finger?->value,
            'templates_served' => $served,
            'issued_to_id' => $actor?->getKey(),
            'issued_ip' => request()?->ip(),
            'issued_at' => now(),
            'expires_at' => now()->addMinutes($minutes),
        ]);
    }

    /**
     * Record the attempt.
     *
     * Logged whatever the outcome, including the failures. A run of
     * "no_such_beneficiary" against made-up IDs is what probing looks like,
     * and it is invisible if only the successes are written down.
     *
     * The template is never in the payload. The national ID is, because
     * without it the record cannot answer "who was asked about", which is the
     * whole point of keeping it.
     */
    private function audit(
        ?User $actor,
        ?Farmer $farmer,
        ?FingerPosition $finger,
        int $served,
        string $outcome,
        string $claimedId,
    ): void {
        Auditor::log(
            'farmer.fingerprint.served_for_verification',
            $farmer,
            [
                'claimed_national_id' => $claimedId,
                'finger' => $finger?->value,
                'templates_served' => $served,
                'result' => $outcome,
            ],
            $actor,
            $outcome === 'served' ? AuditEvent::OUTCOME_SUCCESS : AuditEvent::OUTCOME_FAILURE,
            'biometrics',
        );
    }
}
