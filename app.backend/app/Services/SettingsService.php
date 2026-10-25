<?php

namespace App\Services;

use App\Enums\VoucherCodeFormat;
use App\Models\SystemSetting;
use App\Models\User;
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

    private const CACHE_PREFIX = 'setting:';

    private const CACHE_SECONDS = 60;

    /**
     * The raw stored value, or null when nothing is stored.
     */
    public function get(string $key): ?string
    {
        $value = Cache::remember(
            self::CACHE_PREFIX.$key,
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

        Cache::forget(self::CACHE_PREFIX.$key);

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
    public function flush(): void
    {
        Cache::forget(self::CACHE_PREFIX.self::VOUCHER_CODE_FORMAT);
    }
}
