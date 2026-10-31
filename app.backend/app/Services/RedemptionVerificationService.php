<?php

namespace App\Services;

use App\Enums\VerificationMethod;
use App\Enums\VerificationPolicy;
use App\Models\AuditEvent;
use App\Models\Farmer;
use App\Models\User;
use App\Models\VerificationTicket;
use App\Models\Voucher;
use App\Support\Redemptions\VerifiedBy;
use Illuminate\Validation\ValidationException;

/**
 * Decides whether the person at the counter has been proved to be the person
 * entitled, and records how.
 *
 * ## Why this is its own class
 *
 * [RedemptionService] answers "does this entitlement exist, and is this bag
 * still owed". That is a question about records. This answers "is the human
 * standing there the right human", which is a question about evidence, has a
 * different failure mode, and is the one a guessable voucher number leaves
 * wide open.
 *
 * Keeping them apart means the rule can be read in one sitting, and means
 * nobody weakens it by accident while editing the hand-over loop.
 *
 * ## The three rules
 *
 * 1. **A method is always required.** There is no path through this class that
 *    writes a redemption with nothing recorded. Not a default, not a nullable
 *    shortcut, not an "unknown" case.
 * 2. **A fingerprint claim must be anchored.** The match happens on the
 *    device, so the server cannot verify it. What the server can demand is a
 *    live [VerificationTicket]: evidence that this user fetched this
 *    beneficiary's template minutes ago. Without one, `FINGERPRINT` is just
 *    the strongest-looking word in the enum typed into a form.
 * 3. **Going without needs a name against it.** An override is allowed —
 *    turning away an entitled beneficiary who cannot produce either factor is
 *    a worse outcome than a recorded decision — but it needs its own
 *    permission, a written reason, and a flag M&E can filter on.
 *
 * ## What this is honest about
 *
 * A ticket does not prove a finger matched. The device says it did, and the
 * device is software on a phone in somebody's hand. This is a chain of
 * accountability, not cryptography: the dealer's account, the beneficiary's
 * identity, the time and the address are all pinned to a server-side event
 * that cannot be produced retrospectively or in bulk. That is a real and
 * useful property. It is not the same as proof, and the difference is written
 * down rather than glossed over. See
 * `documentation/redemption-verification.md`.
 */
class RedemptionVerificationService
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Check the verification claim on a hand-over request and return what to
     * write against every row.
     *
     * Called inside [RedemptionService]'s transaction, after the voucher is
     * locked and the collector resolved, and before any row is written — so a
     * refusal here means nothing was handed over on the record.
     *
     * The ticket is *not* spent here. Spending it is [consume], called once
     * the rows exist, so a request that fails further down does not burn a
     * ticket the beneficiary then has to earn again by scanning.
     *
     * @param  array<string, mixed>  $data  the validated redemption request
     * @param  Farmer|null  $collector  the group leader collecting, when it is not the beneficiary
     *
     * @throws ValidationException when the claim does not stand up
     */
    public function check(
        array $data,
        Voucher $voucher,
        ?Farmer $collector,
        ?User $actor,
    ): VerifiedBy {
        $policy = $this->settings->verificationPolicy();
        $method = $this->method($data);

        // Who the proof has to be about. When a group leader collects for a
        // member it is the LEADER standing at the counter, so the leader is
        // who must be verified. Checking the absent beneficiary's fingerprint
        // would be checking a finger nobody present has.
        $subject = $collector ?? $voucher->farmer;

        if ($subject === null) {
            // A voucher with no farmer cannot have a person verified against
            // it. Nothing in the pipeline should produce one, and if something
            // has, a hand-over is not the moment to pass over it quietly.
            throw ValidationException::withMessages([
                'verification_method' => 'This voucher has no beneficiary on record, so no identity can be verified '
                    .'against it. Report this voucher to the programme office.',
            ]);
        }

        if ($method->requiresOverridePermission() && ! $this->mayOverride($actor)) {
            $this->audit($actor, $voucher, $subject, $method, $policy, 'override_not_permitted');

            throw ValidationException::withMessages([
                'verification_method' => $policy->refusalFor(VerificationMethod::OVERRIDE),
            ]);
        }

        if (! $method->requiresOverridePermission() && ! $policy->accepts($method)) {
            // A method the policy does not accept — today, only a card check
            // under the fingerprint-only policy. Somebody with the override
            // permission can still proceed, but they have to ask for an
            // override explicitly: that is a different record, and quietly
            // upgrading a card check into one would hide the decision.
            $this->audit($actor, $voucher, $subject, $method, $policy, 'method_not_accepted');

            throw ValidationException::withMessages([
                'verification_method' => $policy->refusalFor($method),
            ]);
        }

        $note = trim((string) ($data['verification_note'] ?? '')) ?: null;

        if ($method->requiresReason() && ($note === null || mb_strlen($note) < 10)) {
            throw ValidationException::withMessages([
                'verification_note' => 'Say in a sentence why this hand-over is going out without a fingerprint '
                    .'or an ID card. It is kept against your name and read by the programme office.',
            ]);
        }

        $ticket = $method->isBiometric()
            ? $this->resolveTicket($data, $voucher, $subject, $actor, $policy)
            : null;

        $verified = new VerifiedBy(
            method: $method,
            policy: $policy,
            ticket: $ticket,
            score: isset($data['verification_score']) ? (int) $data['verification_score'] : null,
            finger: $this->finger($data, $ticket),
            note: $note,
            offline: $method->isBiometric() && $ticket === null,
            subject: $subject,
        );

        $this->audit($actor, $voucher, $subject, $method, $policy, 'accepted', $verified);

        return $verified;
    }

    /**
     * Spend the ticket, now that the hand-over is on the record.
     *
     * Single use, and the update is conditional on it still being unspent, so
     * two requests racing for one ticket cannot both claim it. Called inside
     * the same transaction as the rows.
     *
     * A ticket that somehow goes out twice is a question for an investigator,
     * not a reason to roll back a hand-over that physically happened — the
     * rows still record what was checked, and the single `used_for_voucher_id`
     * names only one of them, which is what makes the duplicate visible.
     */
    public function consume(VerifiedBy $verified, Voucher $voucher): void
    {
        if ($verified->ticket === null) {
            return;
        }

        VerificationTicket::query()
            ->whereKey($verified->ticket->getKey())
            ->whereNull('used_at')
            ->update([
                'used_at' => now(),
                'used_for_voucher_id' => $voucher->getKey(),
            ]);
    }

    /**
     * How many beneficiaries could be verified by fingerprint today.
     *
     * Reported next to the policy choice, because tightening to
     * fingerprint-only before coverage is high does not make the programme
     * safer — it moves every uncovered beneficiary onto the override path,
     * which is one dealer's word instead of a document.
     *
     * Counted over VALIDATED beneficiaries only: those are the people who will
     * actually arrive at a counter. Including the pending and the rejected
     * would understate coverage and make the figure useless for the one
     * decision it exists to inform.
     *
     * @return array{enrolled: int, validated: int, percent: float, uncovered: int}
     */
    public function biometricCoverage(): array
    {
        $validated = Farmer::query()->where('validation_status', 'VALIDATED')->count();

        $enrolled = Farmer::query()
            ->where('validation_status', 'VALIDATED')
            ->whereHas('fingerprints')
            ->count();

        return [
            'enrolled' => $enrolled,
            'validated' => $validated,
            'percent' => $validated > 0 ? round($enrolled / $validated * 100, 1) : 0.0,
            'uncovered' => max(0, $validated - $enrolled),
        ];
    }

    /**
     * The claimed method, refusing anything the request did not state.
     *
     * No default. The absence of a method is not a method, and a system that
     * guesses one here is back to handing out fertiliser on the strength of a
     * number. The request layer validates the field too; this is the copy that
     * matters, because it is the one the service cannot be called around.
     *
     * @param  array<string, mixed>  $data
     */
    private function method(array $data): VerificationMethod
    {
        $raw = $data['verification_method'] ?? null;

        if ($raw instanceof VerificationMethod) {
            return $raw;
        }

        $method = is_string($raw) ? VerificationMethod::tryFrom(strtoupper(trim($raw))) : null;

        if ($method === null) {
            throw ValidationException::withMessages([
                'verification_method' => 'Say how you checked that this is the right person: their fingerprint, '
                    .'or their national ID card.',
            ]);
        }

        return $method;
    }

    /**
     * Find and validate the ticket behind a fingerprint claim.
     *
     * Returns null for an offline match, which is a legitimate case — the
     * handset's own search runs with no network, so no ticket could have been
     * issued — but only when the request says so plainly. An offline claim is
     * recorded as offline, because it is weaker evidence than one the server
     * can corroborate and both halves have to stay visible.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveTicket(
        array $data,
        Voucher $voucher,
        Farmer $subject,
        ?User $actor,
        VerificationPolicy $policy,
    ): ?VerificationTicket {
        $id = $data['verification_ticket_id'] ?? null;

        if (! is_string($id) || $id === '') {
            if (! empty($data['verification_offline'])) {
                return null;
            }

            throw ValidationException::withMessages([
                'verification_ticket_id' => 'Look the beneficiary up and scan their finger before confirming. '
                    .'A fingerprint check has to be done here, not recorded afterwards.',
            ]);
        }

        /** @var ?VerificationTicket $ticket */
        $ticket = VerificationTicket::query()->find($id);

        if ($ticket === null) {
            $this->audit($actor, $voucher, $subject, VerificationMethod::FINGERPRINT, $policy, 'ticket_unknown');

            throw ValidationException::withMessages([
                'verification_ticket_id' => 'That fingerprint check is not on record. Scan the finger again.',
            ]);
        }

        // The ticket names who the template was for. A ticket for one
        // beneficiary must never pay out another's voucher, and this is the
        // check that makes a ticket more than a receipt for "somebody scanned
        // something".
        if ($ticket->farmer_id !== $subject->getKey()) {
            $this->audit($actor, $voucher, $subject, VerificationMethod::FINGERPRINT, $policy, 'ticket_wrong_person');

            throw ValidationException::withMessages([
                'verification_ticket_id' => 'That fingerprint check was for a different person. Look up the '
                    .'beneficiary who is collecting and scan their finger.',
            ]);
        }

        if ($ticket->isSpent()) {
            $this->audit($actor, $voucher, $subject, VerificationMethod::FINGERPRINT, $policy, 'ticket_already_used');

            throw ValidationException::withMessages([
                'verification_ticket_id' => 'That fingerprint check has already been used for a hand-over. '
                    .'Scan the finger again for this one.',
            ]);
        }

        if ($ticket->hasExpired()) {
            $this->audit($actor, $voucher, $subject, VerificationMethod::FINGERPRINT, $policy, 'ticket_expired');

            throw ValidationException::withMessages([
                'verification_ticket_id' => 'That fingerprint check is too old to use now. Scan the finger again.',
            ]);
        }

        // Issued to one account, spendable by that account. Otherwise a
        // fingerprint check done at one shop could authorise a hand-over at
        // another, which is the opposite of what it is for.
        if ($actor !== null && $ticket->issued_to_id !== null && $ticket->issued_to_id !== $actor->getKey()) {
            $this->audit($actor, $voucher, $subject, VerificationMethod::FINGERPRINT, $policy, 'ticket_other_user');

            throw ValidationException::withMessages([
                'verification_ticket_id' => 'That fingerprint check was done by a different user. Scan the finger '
                    .'on this device.',
            ]);
        }

        return $ticket;
    }

    /**
     * Which finger was used. The ticket is believed over the request: the
     * ticket is what the server actually served.
     *
     * @param  array<string, mixed>  $data
     */
    private function finger(array $data, ?VerificationTicket $ticket): ?string
    {
        if ($ticket?->finger !== null) {
            return $ticket->finger;
        }

        $finger = $data['verification_finger'] ?? null;

        return is_string($finger) && $finger !== '' ? strtoupper($finger) : null;
    }

    private function mayOverride(?User $actor): bool
    {
        return $actor !== null && $actor->can('redemptions.override_verification');
    }

    /**
     * Record the attempt, accepted or refused.
     *
     * Every refusal too. A run of `ticket_wrong_person` from one account is
     * somebody working out which checks can be skipped, and it is invisible if
     * only the hand-overs that succeeded are written down.
     */
    private function audit(
        ?User $actor,
        Voucher $voucher,
        ?Farmer $subject,
        VerificationMethod $method,
        VerificationPolicy $policy,
        string $outcome,
        ?VerifiedBy $verified = null,
    ): void {
        Auditor::log(
            $outcome === 'accepted' ? 'redemption.verified' : 'redemption.verification_refused',
            $voucher,
            [
                'result' => $outcome,
                'method' => $method->value,
                'policy' => $policy->value,
                'verified_person_id' => $subject?->getKey(),
                'verified_person' => $subject?->full_name,
                'ticket_id' => $verified?->ticket?->getKey(),
                'offline' => $verified?->offline,
                'score' => $verified?->score,
                'overridden' => $method === VerificationMethod::OVERRIDE,
                // The note is the whole value of an override record, so it
                // goes in the audit log as well as on the row: a row can be
                // rewritten by a later migration, the audit log is append-only.
                'note' => $verified?->note,
            ],
            $actor,
            $outcome === 'accepted' ? AuditEvent::OUTCOME_SUCCESS : AuditEvent::OUTCOME_FAILURE,
            'redemptions',
        );
    }
}
