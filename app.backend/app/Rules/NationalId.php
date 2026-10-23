<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A Malawi National Registration Bureau ID: exactly eight characters, letters
 * and digits only.
 *
 * One class rather than a regex repeated in every request, because this is
 * about to be needed in a third place — the beneficiary import — and three
 * copies of the same pattern is how one of them ends up accepting seven
 * characters.
 *
 * Case is not part of the rule. Callers normalise to upper case before
 * validating (see the farmer requests), so `ab12cd34` and `AB12CD34` are the
 * same person rather than two who slip past the unique index.
 */
class NationalId implements ValidationRule
{
    public const LENGTH = 8;

    public const PATTERN = '/^[A-Z0-9]{8}$/';

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            $fail('The national ID is required.');

            return;
        }

        if (strlen($value) !== self::LENGTH) {
            $fail('The national ID must be exactly '.self::LENGTH.' characters.');

            return;
        }

        if (preg_match(self::PATTERN, $value) !== 1) {
            $fail('The national ID may only contain letters and numbers.');
        }
    }

    /**
     * Whether an already-normalised value is the right shape. The predicate
     * form of validate(), for callers that are sorting data rather than
     * rejecting a form — the beneficiary roster import marks a row's ID as
     * well formed or not instead of refusing the row.
     */
    public static function matches(?string $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    /**
     * What a caller should store: trimmed and upper-cased, so the unique index
     * compares like with like.
     */
    public static function normalise(mixed $value): mixed
    {
        return is_string($value) ? strtoupper(trim($value)) : $value;
    }
}
