<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One beneficiary's fingers, asked for by a handset and taken at a PC.
 *
 * The photo and the templates are encrypted at rest and hidden from
 * serialisation, and both are deleted the moment the handset collects the
 * result (or the request expires). This table is a hand-off, not a store.
 */
class RemoteCaptureRequest extends Model
{
    use BelongsToTenant, HasUuids;

    /** The field app's kind: the PC takes fingerprints for a new record. */
    public const CAPTURE = 'CAPTURE';

    /** The dealer's kind: the PC checks the person collecting (2026-11-25). */
    public const VERIFY = 'VERIFY';

    public const PENDING = 'PENDING';

    public const COMPLETED = 'COMPLETED';

    public const COLLECTED = 'COLLECTED';

    public const CANCELLED = 'CANCELLED';

    public const EXPIRED = 'EXPIRED';

    protected $guarded = [];

    protected $hidden = ['photo', 'templates'];

    protected function casts(): array
    {
        return [
            'photo' => 'encrypted',
            'templates' => 'encrypted:array',
            'fingers' => 'array',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'collected_at' => 'datetime',
            'verification_score' => 'integer',
        ];
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(RemoteCaptureStation::class, 'station_id');
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::PENDING, self::COMPLETED], true)
            && $this->expires_at->isFuture();
    }
}
