<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One input handed over against one voucher — the unit of redemption.
 *
 * Every package item is its own transaction, whether the farmer collects the
 * whole package in one visit or a bag at a time over weeks. Nothing is
 * lumped: three bags are three rows, each with its own dealer, time and
 * collector. Rows handed over in the same request share a `client_reference`
 * and a `redeemed_at`; the one that handed over the last outstanding input
 * carries `completes_voucher`.
 *
 * The name, unit and quantity are copied from the package item at the moment
 * of collection, so the record keeps saying what was actually handed over.
 * The database's `UNIQUE (voucher_id, package_item_id)` is the rule that the
 * same bag cannot be collected twice, and it lives there because that is
 * where two racing requests cannot both get past it.
 */
#[Fillable([
    'voucher_id',
    'package_item_id',
    'input_name',
    'unit',
    'quantity',
    'agro_dealer_id',
    'redeemed_by_user_id',
    'collected_by',
    'collected_by_farmer_id',
    'completes_voucher',
    'client_reference',
    'channel',
    'gps_lat',
    'gps_lng',
    'notes',
    'redeemed_at',
])]
class Redemption extends Model
{
    use HasFactory, HasUuids;

    /** The beneficiary collected in person. */
    public const COLLECTED_BY_FARMER = 'FARMER';

    /**
     * An office bearer of the beneficiary's group collected on their behalf —
     * the programme's fallback when the farmer cannot be verified in person.
     */
    public const COLLECTED_BY_GROUP_LEADER = 'GROUP_LEADER';

    public const COLLECTED_BY = [self::COLLECTED_BY_FARMER, self::COLLECTED_BY_GROUP_LEADER];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'gps_lat' => 'float',
            'gps_lng' => 'float',
            'completes_voucher' => 'boolean',
            'redeemed_at' => 'datetime',
        ];
    }

    /** "NPK 50kg" — how the input reads on a slip, an SMS or a list row. */
    public function label(): string
    {
        $qty = rtrim(rtrim(number_format((float) $this->quantity, 2, '.', ''), '0'), '.');

        return trim($this->input_name.' '.$qty.($this->unit ?? ''));
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function packageItem(): BelongsTo
    {
        return $this->belongsTo(PackageItem::class);
    }

    public function agroDealer(): BelongsTo
    {
        return $this->belongsTo(AgroDealer::class);
    }

    public function redeemedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'redeemed_by_user_id');
    }

    /** The group leader who collected, when `collected_by` is GROUP_LEADER. */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(Farmer::class, 'collected_by_farmer_id');
    }
}
