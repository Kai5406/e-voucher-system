<?php

namespace App\Enums;

/**
 * How much proof the programme demands at the counter.
 *
 * ## There is no "off"
 *
 * Deliberately. Two cases, and both of them require a second factor; they
 * differ only in whether a human check is allowed to stand in for a
 * fingerprint. Phase 3 exists because a voucher number alone must never
 * authorise a hand-over, and a setting that could switch that back on would
 * undo the phase on a Tuesday afternoon with nobody noticing.
 *
 * An individual hand-over can still go out without either factor — see
 * [VerificationMethod::OVERRIDE] — but that is a named person taking
 * responsibility in writing, not a configuration state.
 *
 * ## Why this is a setting and not a constant
 *
 * Biometric enrolment is not finished and will never be perfect. Fingers worn
 * flat by hoe handles, beneficiaries enrolled before the scanner worked,
 * handsets that break mid-season. Demanding a fingerprint from everybody on
 * day one would turn a data-coverage problem into beneficiaries sent home
 * empty-handed.
 *
 * So the programme starts on [SECOND_FACTOR], watches the enrolment coverage
 * figure, and tightens to [BIOMETRIC] when the coverage justifies it. That is
 * a programme decision made by people watching a number, which is exactly the
 * kind of decision that belongs in `system_settings` rather than in a release.
 */
enum VerificationPolicy: string
{
    /**
     * A fingerprint match **or** a checked national ID card. Either is enough.
     *
     * The starting position, and the honest one while enrolment coverage is
     * incomplete. It still closes the hole phase 3 is about: the code on its
     * own is never enough.
     */
    case SECOND_FACTOR = 'SECOND_FACTOR';

    /**
     * A fingerprint match, and nothing else will do.
     *
     * The destination, not the start. Everything a card cannot survive — being
     * borrowed, shared, sold, or presented by a relative "collecting on their
     * behalf" — this rules out.
     *
     * Switching here before coverage is high enough does not improve security;
     * it moves every excluded beneficiary onto the override path, which is
     * worse than the card check it replaced because it is one dealer's word
     * instead of a document. The policy endpoint reports coverage next to this
     * choice for that reason.
     */
    case BIOMETRIC = 'BIOMETRIC';

    public function label(): string
    {
        return match ($this) {
            self::SECOND_FACTOR => 'Fingerprint or national ID card',
            self::BIOMETRIC => 'Fingerprint only',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SECOND_FACTOR => 'The counter must check a fingerprint or the beneficiary\'s ID card. '
                .'A voucher number on its own is never enough.',
            self::BIOMETRIC => 'The counter must match a fingerprint. An ID card is not accepted, so '
                .'anybody not enrolled has to go through a written override.',
        };
    }

    /**
     * The methods this policy accepts without an override permission.
     *
     * @return array<int, VerificationMethod>
     */
    public function acceptedMethods(): array
    {
        return match ($this) {
            self::SECOND_FACTOR => [VerificationMethod::FINGERPRINT, VerificationMethod::NATIONAL_ID],
            self::BIOMETRIC => [VerificationMethod::FINGERPRINT],
        };
    }

    public function accepts(VerificationMethod $method): bool
    {
        return in_array($method, $this->acceptedMethods(), true);
    }

    /**
     * Why a method was refused, in words a dealer can act on.
     *
     * The message has to tell them what to do next, not just that they are
     * wrong. A refusal that reads "verification method not permitted" sends a
     * dealer arguing with a beneficiary about software.
     */
    public function refusalFor(VerificationMethod $method): string
    {
        if ($this->accepts($method)) {
            return '';
        }

        return match ($method) {
            VerificationMethod::NATIONAL_ID => 'This programme is set to fingerprint-only verification, so an ID '
                .'card is not enough on its own. Ask the beneficiary to scan a finger. If their fingerprint will '
                .'not read, an administrator has to authorise the hand-over.',
            VerificationMethod::OVERRIDE => 'Handing over without a fingerprint or an ID card needs permission you '
                .'do not have. Ask an administrator — they can authorise it, and it will be recorded against their '
                .'name.',
            VerificationMethod::FINGERPRINT => 'A fingerprint match could not be accepted. Look the voucher up again.',
        };
    }

    /**
     * What the system does when nobody has chosen, or the setting cannot be
     * read.
     *
     * [SECOND_FACTOR]. Note which direction that is: not the strictest value,
     * and not the loosest either, because there is no loosest. A broken
     * setting must never stop a counter serving people, and it must never let
     * a bare voucher number through. SECOND_FACTOR is the only value that is
     * both.
     */
    public static function default(): self
    {
        return self::SECOND_FACTOR;
    }

    /**
     * Read a stored or configured value, falling back to [default] rather than
     * failing.
     */
    public static function fromSetting(mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return is_string($value)
            ? (self::tryFrom(strtoupper(trim($value))) ?? self::default())
            : self::default();
    }
}
