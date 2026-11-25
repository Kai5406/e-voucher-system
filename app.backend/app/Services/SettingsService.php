<?php

namespace App\Services;

use App\Enums\VerificationPolicy;
use App\Enums\VoucherCodeFormat;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Cache;

/**
 * Programme settings an administrator can change without a deploy.
 *
 * ## The one rule
 *
 * A missing, unreadable or unrecognised setting must never stop the system. It
 * falls back to the safe default and carries on, because the alternative is an
 * allocation run that dies at 2am over a typo in a settings row.
 *
 * "Safe" is doing work here. For the voucher format the safe answer is RANDOM:
 * if nobody can tell what the setting says, the system must produce codes that
 * are not guessable rather than codes that are.
 *
 * ## Caching
 *
 * Read on nearly every allocation, written a handful of times a year. Cached
 * for a short window and cleared on write, so a change takes effect at once on
 * the node that made it and within a minute everywhere else. Short rather than
 * forever because a cache that only clears on write is a cache that goes stale
 * the first time somebody edits the row by hand.
 */
class SettingsService
{
    /** Which format new voucher numbers take. See [VoucherCodeFormat]. */
    public const VOUCHER_CODE_FORMAT = 'vouchers.code_format';

    /** How much proof the counter must have. See [VerificationPolicy]. */
    public const REDEMPTION_VERIFICATION_POLICY = 'redemptions.verification_policy';

    /**
     * Whether a hand-over must quote the member's PIN. Off by default, and
     * it should stay off until SMS is live: with the log driver nobody has
     * received a PIN.
     */
    public const REDEMPTION_PIN_REQUIRED = 'redemptions.pin_required';

    public const REDEMPTION_PAIRS_TOGETHER = 'redemptions.pairs_together';

    /** Whether the SMS log shows PINs. Only honoured by the log driver. */
    public const SMS_SHOW_PINS = 'sms.show_pins';

    private const CACHE_PREFIX = 'setting:';

    private const CACHE_SECONDS = 60;

    /** Each office caches its own settings. */
    private function cacheKey(string $key): string
    {
        return self::CACHE_PREFIX.(Tenancy::id() ?? 'system').':'.$key;
    }

    /**
     * The raw stored value, or null when nothing is stored.
     */
    public function get(string $key): ?string
    {
        $value = Cache::remember(
            $this->cacheKey($key),
            self::CACHE_SECONDS,
            fn () => SystemSetting::query()->where('key', $key)->value('value') ?? '',
        );

        // '' is the cached form of "nothing stored" — Cache::remember treats a
        // null callback result as a miss and would hit the database every time.
        return $value === '' ? null : $value;
    }

    /**
     * Store a value and say who changed it.
     *
     * Audited rather than silently written. "Who turned sequential numbers on,
     * and when" is a question somebody will ask months later, most likely
     * while standing in front of a printed sheet that does not match the
     * database.
     */
    public function set(string $key, ?string $value, ?User $actor = null, ?string $note = null): void
    {
        $before = $this->get($key);

        SystemSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'note' => $note, 'updated_by_id' => $actor?->getKey()],
        );

        Cache::forget($this->cacheKey($key));

        Auditor::log(
            'setting.changed',
            null,
            ['key' => $key, 'from' => $before, 'to' => $value, 'note' => $note],
            $actor,
            module: 'settings',
        );
    }

    /**
     * The format new voucher numbers take.
     *
     * Falls back through the stored setting, then `config/vouchers.php` (so a
     * deployment can set the starting position), then RANDOM.
     */
    public function voucherCodeFormat(): VoucherCodeFormat
    {
        $stored = $this->get(self::VOUCHER_CODE_FORMAT);

        if ($stored !== null) {
            return VoucherCodeFormat::fromSetting($stored);
        }

        return VoucherCodeFormat::fromSetting(config('vouchers.code_format'));
    }

    /**
     * Change the voucher number format.
     *
     * Changing this does **not** renumber anything that already exists. That
     * is [\App\Services\VoucherRecalibrationService]'s job, it is destructive,
     * and it has to be asked for separately — flipping a setting must never
     * silently invalidate a printed sheet somebody is holding.
     */
    public function setVoucherCodeFormat(
        VoucherCodeFormat $format,
        ?User $actor = null,
        ?string $note = null,
    ): void {
        $this->set(self::VOUCHER_CODE_FORMAT, $format->value, $actor, $note);
    }

    /**
     * Drop the cached copy of every setting this service knows about.
     *
     * For tests and for an administrator who has edited rows by hand.
     */
    /**
     * How much proof the counter must have that the person collecting is the
     * person entitled.
     *
     * Falls back through the stored setting, then `config/redemptions.php`,
     * then SECOND_FACTOR. Note the direction of that fallback: not the
     * strictest value. A policy row that cannot be read must not stop a
     * counter serving people, and it must not let a bare voucher number
     * through either — SECOND_FACTOR is the only value that is both.
     */
    public function verificationPolicy(): VerificationPolicy
    {
        $stored = $this->get(self::REDEMPTION_VERIFICATION_POLICY);

        if ($stored !== null) {
            return VerificationPolicy::fromSetting($stored);
        }

        return VerificationPolicy::fromSetting(config('redemptions.verification_policy'));
    }

    /**
     * Change how much proof the counter must have.
     *
     * Takes effect on the next hand-over and changes nothing already written:
     * every redemption keeps a copy of the policy that was in force on the
     * day, so tightening this does not retroactively turn yesterday's card
     * checks into violations.
     */
    public function setVerificationPolicy(
        VerificationPolicy $policy,
        ?User $actor = null,
        ?string $note = null,
    ): void {
        $this->set(self::REDEMPTION_VERIFICATION_POLICY, $policy->value, $actor, $note);
    }

    public function pinRequired(): bool
    {
        return $this->get(self::REDEMPTION_PIN_REQUIRED) === '1';
    }

    public function setPinRequired(bool $required, ?User $actor = null, ?string $note = null): void
    {
        $this->set(self::REDEMPTION_PIN_REQUIRED, $required ? '1' : '0', $actor, $note);
    }

    /**
     * Whether the members of a shared voucher number must both be present
     * and checked before either is served. On unless the office turned it
     * off: PMU's rule for shared serials (November 2026).
     */
    public function pairsTogether(): bool
    {
        return $this->get(self::REDEMPTION_PAIRS_TOGETHER) !== '0';
    }

    public function setPairsTogether(bool $together, ?User $actor = null, ?string $note = null): void
    {
        $this->set(self::REDEMPTION_PAIRS_TOGETHER, $together ? '1' : '0', $actor, $note);
    }

    /**
     * Whether this office's SMS log shows PINs instead of dots. Off unless
     * the office turned it on. Only the log driver reads it: with the log
     * driver nothing is sent, so the log is the only place a PIN exists.
     */
    public function showPinsInLog(): bool
    {
        return $this->get(self::SMS_SHOW_PINS) === '1';
    }

    public function setShowPinsInLog(bool $show, ?User $actor = null, ?string $note = null): void
    {
        $this->set(self::SMS_SHOW_PINS, $show ? '1' : '0', $actor, $note);
    }

    public function flush(): void
    {
        Cache::forget($this->cacheKey(self::SMS_SHOW_PINS));
        Cache::forget($this->cacheKey(self::REDEMPTION_PAIRS_TOGETHER));
        Cache::forget($this->cacheKey(self::REDEMPTION_PIN_REQUIRED));
        Cache::forget($this->cacheKey(self::VOUCHER_CODE_FORMAT));
        Cache::forget($this->cacheKey(self::REDEMPTION_VERIFICATION_POLICY));
    }
}
