<?php

namespace App\Models\Concerns;

/**
 * What a package — and the voucher issued from it — entitles a farmer to.
 *
 * The programme hands out three kinds of input, and each is its own
 * entitlement: fertilizer, seeds, pesticides. A package covers one of them
 * (its `type` says which) or several at once (a COMBO). A voucher copies the
 * coverage of its package at allocation, the same way it copies the type, so
 * the entitlement rule can be answered from the voucher alone and cannot be
 * changed underneath it by a later package edit.
 *
 * Three booleans rather than a list column: the double-entitlement rule lives
 * in partial unique indexes on `vouchers`, one per axis, and an index needs a
 * column it can test.
 */
trait CoversInputAxes
{
    /**
     * The entitlement axes, in the order they are shown.
     *
     * @var list<string>
     */
    public const AXES = ['FERTILIZER', 'SEEDS', 'PESTICIDES'];

    /**
     * Every package type: one per axis, plus a combo of two or more.
     *
     * @var list<string>
     */
    public const TYPES = ['FERTILIZER', 'SEEDS', 'PESTICIDES', 'COMBO'];

    public const TYPE_COMBO = 'COMBO';

    public function initializeCoversInputAxes(): void
    {
        $this->mergeCasts([
            'covers_fertilizer' => 'boolean',
            'covers_seeds' => 'boolean',
            'covers_pesticides' => 'boolean',
        ]);
    }

    /**
     * A row written with a type but no coverage — a seeder, a test, a script
     * that predates the columns — gets the coverage its type implies rather
     * than covering nothing, which no voucher can honestly do.
     */
    public static function bootCoversInputAxes(): void
    {
        static::saving(function (self $model): void {
            if ($model->covers() !== []) {
                return;
            }

            $type = $model->{$model->coverageTypeAttribute()};
            if (is_string($type) && $type !== '') {
                $model->forceFill(self::coverageFor($type));
            }
        });
    }

    /** The attribute that names the package type on this row. */
    protected function coverageTypeAttribute(): string
    {
        return 'type';
    }

    /** The column that says whether an axis is covered. */
    public static function coverageColumn(string $axis): string
    {
        return 'covers_'.strtolower($axis);
    }

    /**
     * The booleans a type implies. A single-axis type covers itself and
     * nothing else; a combo covers whatever it was told to, and — for the
     * callers that predate pesticides — fertilizer and seeds when not told.
     *
     * @param  list<string>|null  $covers
     * @return array<string, bool>
     */
    public static function coverageFor(string $type, ?array $covers = null): array
    {
        $axes = $type === self::TYPE_COMBO
            ? ($covers ?: ['FERTILIZER', 'SEEDS'])
            : [$type];

        $columns = [];
        foreach (self::AXES as $axis) {
            $columns[self::coverageColumn($axis)] = in_array($axis, $axes, true);
        }

        return $columns;
    }

    /**
     * The axes this row covers, in display order.
     *
     * @return list<string>
     */
    public function covers(): array
    {
        return array_values(array_filter(
            self::AXES,
            fn (string $axis): bool => (bool) $this->{self::coverageColumn($axis)},
        ));
    }

    /**
     * "fertilizer and seeds" — how a list of axes reads in a sentence.
     *
     * @param  list<string>|null  $axes
     */
    public static function describeAxes(?array $axes): string
    {
        $words = array_map(static fn (string $a): string => strtolower($a), $axes ?? []);

        return match (count($words)) {
            0 => 'nothing',
            1 => $words[0],
            default => implode(', ', array_slice($words, 0, -1)).' and '.end($words),
        };
    }
}
