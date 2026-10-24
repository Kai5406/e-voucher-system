<?php

namespace App\Enums;

/**
 * Whose handset the number on a beneficiary's record actually is.
 *
 * Many beneficiaries in Mzimba and Balaka own no phone. Refusing to register
 * them was never an option, and leaving the field blank was worse: the record
 * then looks reachable, an SMS is sent, nothing arrives, and nobody can tell
 * whether the number was wrong or absent.
 *
 * So a number is always captured, and this says who answers it. The point is
 * that it changes what the system is allowed to assume: a voucher code sent to
 * SELF reached the beneficiary, and a code sent to anything else reached a
 * third party who has to hand it on. Those are not the same event and the
 * reports must not count them as one.
 *
 * It is safe only because redemption requires the beneficiary's fingerprint.
 * The code is a reference, not a bearer token — whoever reads the message
 * cannot collect somebody else's fertiliser with it.
 */
enum PhoneOwnership: string
{
    /** The beneficiary's own handset. */
    case SELF = 'SELF';

    /** The FO chairperson, secretary or treasurer. */
    case GROUP_LEADER = 'GROUP_LEADER';

    /** A spouse, child or other household member. */
    case RELATIVE = 'RELATIVE';

    /** A neighbour or anyone else who agreed to pass messages on. */
    case OTHER = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::SELF => 'Their own phone',
            self::GROUP_LEADER => 'A group leader',
            self::RELATIVE => 'A relative',
            self::OTHER => 'Somebody else',
        };
    }

    /**
     * Whether a message to this number reaches the beneficiary directly.
     *
     * Used to decide who must appear on the printed FO voucher sheet: anyone
     * borrowing a phone cannot be relied on to have been told their number, so
     * paper is their real channel.
     */
    public function reachesBeneficiary(): bool
    {
        return $this === self::SELF;
    }

    /**
     * Whether a name has to be captured alongside the number. For a borrowed
     * phone it does: "whose number is this" is unanswerable six months later,
     * and an officer following up a failed delivery needs somebody to ask.
     */
    public function needsOwnerName(): bool
    {
        return $this !== self::SELF;
    }

    public static function default(): self
    {
        return self::SELF;
    }
}
