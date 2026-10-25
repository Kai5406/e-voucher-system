<?php

namespace App\Enums;

/**
 * How the person at the counter was proved to be who they claimed.
 *
 * This is the second factor. The voucher code answers "does this entitlement
 * exist"; this answers "is the person collecting it the person it belongs to".
 * Before phase 3 nothing in the system asked the second question, which was
 * survivable only while every code was unguessable. A sequential code tells
 * anybody holding `MZS014-0001` that `MZS014-0002` exists, so the code stopped
 * being a password and the proof had to move somewhere real.
 *
 * Note what this enum is *not* about: it does not say **who** collected. A
 * group leader collecting for a member is recorded in `collected_by`, and the
 * leader themselves must be proved by one of the methods below. "A leader
 * collected" is not proof of anything on its own — it is a different person to
 * check, not a reason to skip checking.
 */
enum VerificationMethod: string
{
    /**
     * A fingerprint matched 1:1 against the template enrolled for this
     * beneficiary.
     *
     * The strongest thing available, and the only one that cannot be handed to
     * somebody else along with a card. The comparison happens on the device —
     * the matcher is part of the scanner's SDK, and a counter in rural Malawi
     * cannot depend on a signal for the thing it does all day.
     *
     * The server therefore cannot re-run the match. What it *can* do, and
     * does, is refuse a fingerprint claim that is not backed by a
     * [\App\Models\VerificationTicket] — proof that this counter fetched this
     * exact beneficiary's template minutes ago. See
     * [\App\Services\RedemptionVerificationService] for exactly what that
     * does and does not prove.
     */
    case FINGERPRINT = 'FINGERPRINT';

    /**
     * The national ID card was presented, and the dealer checked the photo and
     * the name against the person in front of them.
     *
     * Weaker than a fingerprint, because a card can be borrowed, lent or sold,
     * and because the check is a human one that leaves no evidence. Still far
     * stronger than a number read off a sheet, and it is what the programme
     * has today for the beneficiary whose fingers will not read or whose
     * enrolment never happened.
     */
    case NATIONAL_ID = 'NATIONAL_ID';

    /**
     * Neither of the above. The dealer hands the inputs over and takes
     * personal responsibility for the decision.
     *
     * This exists because the alternative is worse: a beneficiary who is
     * entitled, present, and unable to produce either factor would otherwise
     * be turned away by software. Somebody with authority must be able to say
     * yes.
     *
     * So it is deliberately expensive. It needs its own permission, granted to
     * nobody by default; it needs a written reason; and it is flagged on the
     * row, in the export and in the audit log so that M&E can read every one
     * of them. A pile of overrides from one shop is exactly the pattern this
     * is designed to make visible.
     */
    case OVERRIDE = 'OVERRIDE';

    public function label(): string
    {
        return match ($this) {
            self::FINGERPRINT => 'Fingerprint matched',
            self::NATIONAL_ID => 'National ID card checked',
            self::OVERRIDE => 'Dealer override — no second factor',
        };
    }

    /** What the dealer reads on the confirmation screen before they choose. */
    public function description(): string
    {
        return match ($this) {
            self::FINGERPRINT => 'The beneficiary scanned a finger and it matched their enrolment.',
            self::NATIONAL_ID => 'The beneficiary produced their national ID card and the photo matches.',
            self::OVERRIDE => 'Neither factor is available. You are vouching for this hand-over by name.',
        };
    }

    /** Whether this method is a biometric match rather than a human check. */
    public function isBiometric(): bool
    {
        return $this === self::FINGERPRINT;
    }

    /**
     * Whether the dealer must type a reason.
     *
     * Only the override. For the other two the method *is* the reason, and
     * forcing a free-text box on the normal path trains people to type "ok"
     * and stop reading.
     */
    public function requiresReason(): bool
    {
        return $this === self::OVERRIDE;
    }

    /**
     * Whether using this method needs a permission beyond
     * `redemptions.create`.
     */
    public function requiresOverridePermission(): bool
    {
        return $this === self::OVERRIDE;
    }

    /**
     * Rough ordering, strongest first, for reports that want to rank or group.
     *
     * Not a score and not a threshold: nothing in the code compares these
     * numbers to decide whether a hand-over may proceed. That decision belongs
     * to [VerificationPolicy], where it is explicit.
     */
    public function strength(): int
    {
        return match ($this) {
            self::FINGERPRINT => 3,
            self::NATIONAL_ID => 2,
            self::OVERRIDE => 1,
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $m): string => $m->value, self::cases());
    }
}
