<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One server-issued record that a counter fetched one beneficiary's
 * fingerprint template.
 *
 * Issued by [\App\Services\IdentityVerificationService] whenever a template
 * actually goes out, spent by [\App\Services\RedemptionVerificationService]
 * when a hand-over claims a fingerprint match.
 *
 * Read the migration for what a ticket proves — a real, timed, attributable
 * fetch of this person's template by this user — and, just as importantly,
 * what it does not: the match itself happened on the device, and the device is
 * the one telling us about it.
 */
#[Fillable([
    'farmer_id',
    'finger',
    'templates_served',
    'issued_to_id',
    'issued_ip',
    'issued_at',
    'expires_at',
])]
class VerificationTicket extends Model
{
    use BelongsToTenant, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    public function issuedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_to_id');
    }

    public function usedForVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'used_for_voucher_id');
    }

    public function isSpent(): bool
    {
        return $this->used_at !== null;
    }

    public function hasExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Still spendable: issued, in date, and not already used. */
    public function isLive(): bool
    {
        return ! $this->isSpent() && ! $this->hasExpired();
    }

    /**
     * Tickets that can still be spent.
     *
     * @param  Builder<VerificationTicket>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('used_at')->where('expires_at', '>', now());
    }
}
