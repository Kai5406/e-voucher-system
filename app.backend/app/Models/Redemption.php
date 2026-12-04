<?php

namespace App\Models;

use App\Enums\VerificationMethod;
use App\Enums\VerificationPolicy;
use App\Models\Concerns\BelongsToTenant;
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
    'supplier_id',
    'redeemed_by_user_id',
    'collected_by',
    'collected_by_farmer_id',
    'verification_method',
    'verification_policy',
    'verification_ticket_id',
    'verification_score',
    'verification_finger',
    'verification_note',
    'verification_overridden',
    'verification_offline',
    'completes_voucher',
    'pin_verified',
    'client_reference',
    'channel',
    'gps_lat',
    'gps_lng',
    'notes',
    'redeemed_at',
])]
class Redemption extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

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
            'pin_verified' => 'boolean',
            'verification_method' => VerificationMethod::class,
            'verification_policy' => VerificationPolicy::class,
            'verification_overridden' => 'boolean',
            'verification_offline' => 'boolean',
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

    /** The agro-dealer (company) the inputs were given out for. */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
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

    /**
     * The server-issued record that the counter fetched this person's
     * fingerprint template. Only present on a fingerprint hand-over that was
     * made online.
     */
    public function verificationTicket(): BelongsTo
    {
        return $this->belongsTo(VerificationTicket::class, 'verification_ticket_id');
    }

    /**
     * How the collector was proved, in one line, for a slip or a list row.
     *
     * A null method means exactly one thing: this hand-over happened before
     * the programme required a second factor. It is said in those words,
     * because a blank in this column reads as "nothing to see" and a tick
     * would be a lie.
     */
    public function verificationSummary(): string
    {
        if ($this->verification_method === null) {
            return 'Not recorded — handed over before verification was required';
        }

        return match (true) {
            $this->verification_method === VerificationMethod::OVERRIDE => 'Override — no fingerprint or ID card',
            $this->verification_method === VerificationMethod::FINGERPRINT && $this->verification_offline => 'Fingerprint matched on the device (offline)',
            default => $this->verification_method->label(),
        };
    }
}
