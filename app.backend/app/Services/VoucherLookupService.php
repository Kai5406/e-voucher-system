<?php

namespace App\Services;

use App\Models\Voucher;
use App\Models\VoucherCodeHistory;
use Illuminate\Support\Collection;

/**
 * Find a voucher by any code it has ever had.
 *
 * ## Why this exists
 *
 * A voucher number escapes the moment it is issued: onto a printed sheet, into
 * an SMS, into a dealer's notebook, onto a scrap of paper in a pocket. If the
 * programme later renumbers — and it may, because the format is still being
 * argued about — none of those copies change.
 *
 * So somebody will arrive at a counter holding a number the system no longer
 * uses. The only acceptable answer is to serve them. Any other answer turns a
 * decision taken in an office into a person sent home empty-handed, and they
 * will have no idea why.
 *
 * Every lookup in the system must therefore go through here rather than
 * querying `vouchers.voucher_code` directly. A direct query is not a shortcut,
 * it is the bug.
 */
class VoucherLookupService
{
    /**
     * The voucher for [$code], whether that is its current number or one it
     * used to carry. Null if no voucher ever had it.
     *
     * @param  list<string>  $with  relations to eager load
     */
    public function find(string $code, array $with = []): ?Voucher
    {
        $normalised = self::normalise($code);

        if ($normalised === '') {
            return null;
        }

        $voucher = Voucher::query()
            ->when($with !== [], fn ($q) => $q->with($with))
            ->where('voucher_code', $normalised)
            ->first();

        if ($voucher !== null) {
            return $voucher;
        }

        // Not a live code. It may still be one this voucher used to carry.
        $voucherId = VoucherCodeHistory::query()
            ->where('code', $normalised)
            ->value('voucher_id');

        if ($voucherId === null) {
            // A printed number held by exactly one voucher is that voucher.
            // One shared by two members is not an answer: see [members].
            $byNumber = Voucher::query()
                ->when($with !== [], fn ($q) => $q->with($with))
                ->where('voucher_number', $normalised)
                ->limit(2)
                ->get();

            return $byNumber->count() === 1 ? $byNumber->first() : null;
        }

        return Voucher::query()
            ->when($with !== [], fn ($q) => $q->with($with))
            ->whereKey($voucherId)
            ->first();
    }

    /**
     * Whether [$code] is an old number rather than the voucher's current one.
     *
     * Worth telling the dealer: "this number was replaced, the current one is
     * X" lets them correct the beneficiary's paperwork instead of leaving two
     * numbers in circulation for ever.
     */
    public function isRetired(string $code): bool
    {
        $normalised = self::normalise($code);

        return $normalised !== ''
            && ! Voucher::query()->where('voucher_code', $normalised)->exists()
            && VoucherCodeHistory::query()->where('code', $normalised)->exists();
    }

    /**
     * Every code a voucher has ever carried, oldest first, current last.
     *
     * @return list<array{code: string, format: string|null, status: string, retired_at: string|null}>
     */
    public function history(Voucher $voucher): array
    {
        $retired = VoucherCodeHistory::query()
            ->where('voucher_id', $voucher->getKey())
            ->orderBy('retired_at')
            ->get()
            ->map(fn (VoucherCodeHistory $row): array => [
                'code' => $row->code,
                'format' => $row->format?->value,
                'status' => 'RETIRED',
                'retired_at' => $row->retired_at?->toIso8601String(),
            ])
            ->all();

        $retired[] = [
            'code' => $voucher->voucher_code,
            'format' => $voucher->voucher_code_format?->value,
            'status' => 'CURRENT',
            'retired_at' => null,
        ];

        return $retired;
    }

    /**
     * How a code is written down everywhere.
     *
     * Upper case and trimmed, because codes are read aloud, typed by hand and
     * scanned, and `mzs014-0001 ` must be the same code as `MZS014-0001`.
     */
    public function members(string $number): Collection
    {
        $normalised = self::normalise($number);

        return $normalised === ''
            ? collect()
            : Voucher::query()
                ->with('farmer:id,full_name,farmer_code')
                ->where('voucher_number', $normalised)
                ->orderBy('voucher_code')
                ->get();
    }

    public static function normalise(?string $code): string
    {
        return strtoupper(trim((string) $code));
    }
}
