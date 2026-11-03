<?php

namespace App\Services;

use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherPin;
use App\Services\Sms\VoucherNotifier;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Each member's secret PIN (2026-11-03).
 *
 * Two members share one printed voucher number; the PIN is what is theirs
 * alone. The fingerprint stays the main proof at the counter, and the PIN is
 * the second factor, or the fallback when a finger will not read.
 *
 * Rules, each for a reason:
 *
 *  - **Six digits, from the CSPRNG.** A million combinations, and with the
 *    lockout below a guesser gets three tries a day.
 *  - **Only a hash is kept.** A lost PIN is replaced, never read back, so a
 *    database dump on this (compromised) host gives nobody a PIN.
 *  - **Three wrong tries lock it until midnight, Malawi time.** Long enough
 *    to stop guessing, short enough that a farmer who mistyped can come back
 *    tomorrow without an officer.
 *  - **A new PIN replaces the old one at once** and clears the lock.
 *
 * The SMS carrying it is the only place the PIN exists in clear, and the
 * outbox encrypts it until it is sent and wipes it after (see OutboxService).
 */
class VoucherPinService
{
    public const LENGTH = 6;

    public const MAX_ATTEMPTS = 3;

    public function __construct(private readonly VoucherNotifier $notifier) {}

    /**
     * Make a new PIN for this member and send it to them. Replaces any PIN
     * the voucher had.
     */
    public function issue(Voucher $voucher, ?User $actor = null, string $reason = 'allocated'): VoucherPin
    {
        $pin = self::draw();

        $record = VoucherPin::query()->updateOrCreate(
            ['voucher_id' => $voucher->getKey()],
            [
                'pin_hash' => Hash::make($pin),
                'issued_at' => now(),
                'issued_by_id' => $actor?->getKey(),
                'reason' => $reason,
                'failed_attempts' => 0,
                'last_failed_at' => null,
                'locked_until' => null,
            ],
        );

        // Never the PIN itself. What was done, to which voucher, by whom.
        Auditor::log('voucher.pin_issued', $voucher, ['reason' => $reason], $actor, module: 'vouchers');

        $this->notifier->voucherPin($voucher, $pin);

        return $record;
    }

    /**
     * Check a PIN typed at the counter. Throws with a reason the dealer can
     * read out; returns quietly when it matches.
     *
     * Runs outside any transaction: a refusal is audited and counted, and
     * neither may be rolled back by the refusal it records.
     */
    public function verify(Voucher $voucher, ?string $pin, ?User $actor = null): void
    {
        $record = VoucherPin::query()->where('voucher_id', $voucher->getKey())->first();

        if ($record === null) {
            throw ValidationException::withMessages([
                'pin' => 'No PIN has been sent for this voucher yet. Ask an extension officer to send one.',
            ]);
        }

        if ($record->isLocked()) {
            throw ValidationException::withMessages([
                'pin' => 'Too many wrong PINs today. This voucher is locked until midnight.',
            ]);
        }

        // A lock that has run out starts a fresh count.
        if ($record->locked_until !== null) {
            $record->forceFill(['failed_attempts' => 0, 'locked_until' => null])->save();
        }

        $pin = preg_replace('/\D/', '', (string) $pin);

        if ($pin === '' || ! Hash::check($pin, $record->pin_hash)) {
            $attempts = $record->failed_attempts + 1;
            $locked = $attempts >= self::MAX_ATTEMPTS;

            $record->forceFill([
                'failed_attempts' => $attempts,
                'last_failed_at' => now(),
                'locked_until' => $locked ? self::midnight() : null,
            ])->save();

            Auditor::log($locked ? 'voucher.pin_locked' : 'voucher.pin_failed', $voucher, [
                'attempts' => $attempts,
            ], $actor, module: 'vouchers');

            $left = self::MAX_ATTEMPTS - $attempts;

            throw ValidationException::withMessages([
                'pin' => $locked
                    ? 'Wrong PIN. That was the last try: this voucher is locked until midnight.'
                    : "Wrong PIN. {$left} ".($left === 1 ? 'try' : 'tries').' left today.',
            ]);
        }

        $record->forceFill([
            'failed_attempts' => 0,
            'last_failed_at' => null,
            'last_verified_at' => now(),
        ])->save();
    }

    public function hasPin(Voucher $voucher): bool
    {
        return VoucherPin::query()->where('voucher_id', $voucher->getKey())->exists();
    }

    /**
     * Six digits, never a run nobody would believe is secret: one digit six
     * times, or a straight count up or down.
     */
    public static function draw(): string
    {
        do {
            $pin = str_pad((string) random_int(0, 999_999), self::LENGTH, '0', STR_PAD_LEFT);
        } while (self::isObvious($pin));

        return $pin;
    }

    public static function isObvious(string $pin): bool
    {
        if (count(array_unique(str_split($pin))) === 1) {
            return true;
        }

        return str_contains('0123456789', $pin) || str_contains('9876543210', $pin);
    }

    /** The end of today where the farmer is. */
    private static function midnight(): CarbonInterface
    {
        return now(config('app.display_timezone', 'Africa/Blantyre'))->endOfDay()->utc();
    }
}
