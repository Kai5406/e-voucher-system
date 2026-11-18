<?php

namespace App\Models;

use App\Enums\VoucherCodeFormat;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\CoversInputAxes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'voucher_code',
    'voucher_number',
    'qr_payload',
    'season_id',
    'package_id',
    'package_type',
    'covers_fertilizer',
    'covers_seeds',
    'covers_pesticides',
    'farmer_id',
    'group_id',
    'status',
    'issued_at',
    'redeemed_at',
    'expires_at',
    'allocated_by_id',
    // Which format the number is in, and whether it came off a pre-generated
    // roster line. Both are read by the renumbering path.
    'voucher_code_format',
    'code_from_roster',
])]
class Voucher extends Model
{
    use BelongsToTenant;

    public const STATUS_ISSUED = 'ISSUED';

    /** Some inputs collected, at least one still outstanding. */
    public const STATUS_PARTIALLY_REDEEMED = 'PARTIALLY_REDEEMED';

    public const STATUS_REDEEMED = 'REDEEMED';

    public const STATUS_CANCELLED = 'CANCELLED';

    public const STATUS_EXPIRED = 'EXPIRED';

    use CoversInputAxes, HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'redeemed_at' => 'datetime',
            'expires_at' => 'datetime',
            'voucher_code_format' => VoucherCodeFormat::class,
            'code_from_roster' => 'boolean',
        ];
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function allocatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by_id');
    }

    /**
     * Every input handed over against this voucher, in the order it happened.
     * One row per package item: as many rows as the package has items once it
     * is fully collected, however many visits that took.
     */
    public function redemptions(): HasMany
    {
        return $this->hasMany(Redemption::class)->orderBy('redeemed_at')->orderBy('id');
    }

    /** The most recent hand-over — what a slip or a list row shows. */
    public function latestRedemption(): HasOne
    {
        return $this->hasOne(Redemption::class)->latestOfMany('redeemed_at');
    }

    protected function coverageTypeAttribute(): string
    {
        return 'package_type';
    }

    /** Live from the entitlement's point of view: ISSUED or part-collected. */
    /**
     * The member's PIN, as a hash. See VoucherPinService.
     *
     * @return HasOne<VoucherPin, $this>
     */
    public function pin(): HasOne
    {
        return $this->hasOne(VoucherPin::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_ISSUED, self::STATUS_PARTIALLY_REDEEMED], true);
    }
}
