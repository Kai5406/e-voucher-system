<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A Malawi mobile number, in whatever form field staff typed it.
 *
 * The normalising logic already existed, but it lived inside
 * `NotificationDispatcher` and ran at *send* time. That is far too late: a
 * number mistyped in a village is then discovered days afterwards, as an
 * outbox row that cannot be addressed, with nobody left who can read the
 * number off the person's own handset. This class moves the same rules to
 * capture time, where the officer is still standing in front of them.
 *
 * It matters more than it looks, because a voucher code is delivered by SMS.
 * A wrong digit is not a cosmetic data problem — it is a beneficiary who never
 * learns their number.
 *
 * Shaped like {@see NationalId}: a validation rule for forms, plus static
 * `normalise()` and `matches()` for callers that are sorting data rather than
 * rejecting it.
 */
class PhoneNumber implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            $fail('A phone number is required.');

            return;
        }

        if (self::normalise($value) === null) {
            // The length is named because it is the mistake that actually
            // happens: a digit dropped while typing, or two numbers run
            // together in one field.
            $fail(
                'That is not a usable Malawi mobile number. It needs '
                .self::subscriberLength().' digits after the 0, for example 0888123456.'
            );
        }
    }

    /**
     * Turn a locally-captured number into E.164, or null when it cannot be one.
     *
     * Accepts "0888 123 456", "265888123456", "+265-888-123-456" and the bare
     * subscriber number, because field staff type all of them. Returns a
     * single spelling so that the same handset is one number in the database
     * rather than four, which is what lets duplicate detection work at all.
     */
    public static function normalise(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        $countryCode = self::countryCode();
        $nationalPrefix = self::nationalPrefix();

        if (str_starts_with($digits, $countryCode)) {
            // Already international: 265888123456, with or without a leading +.
            $national = substr($digits, strlen($countryCode));
        } elseif ($nationalPrefix !== '' && str_starts_with($digits, $nationalPrefix)) {
            // Local trunk form: 0888123456.
            $national = substr($digits, strlen($nationalPrefix));
        } else {
            // Bare subscriber number: 888123456.
            $national = $digits;
        }

        // Malawi mobile subscriber numbers are nine digits. Anything shorter is
        // a truncated entry and anything longer is two numbers run together —
        // both would be billed and then silently discarded by the carrier.
        if (strlen($national) !== self::subscriberLength()) {
            return null;
        }

        return '+'.$countryCode.$national;
    }

    /**
     * Whether a value can become a real number. The predicate form of
     * validate(), for callers that classify rather than refuse.
     */
    public static function matches(?string $value): bool
    {
        return self::normalise($value) !== null;
    }

    /**
     * How to show a stored number back to somebody: +265888123456 reads as
     * 0888 123 456 to the officer who typed it. Anything that is not a stored
     * E.164 number comes back untouched, because a half-formatted number is
     * harder to check against a handset than the raw one.
     */
    public static function forHumans(?string $e164): ?string
    {
        if ($e164 === null) {
            return null;
        }

        $normalised = self::normalise($e164);
        if ($normalised === null) {
            return $e164;
        }

        $national = substr($normalised, 1 + strlen(self::countryCode()));
        $prefix = self::nationalPrefix();

        return trim($prefix.rtrim(chunk_split($national, 3, ' ')));
    }

    private static function countryCode(): string
    {
        return (string) config('sms.country_code', '265');
    }

    private static function nationalPrefix(): string
    {
        return (string) config('sms.national_prefix', '0');
    }

    private static function subscriberLength(): int
    {
        return (int) config('sms.subscriber_length', 9);
    }
}
