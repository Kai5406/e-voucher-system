<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-time permission to redo named parts of one farmer's record. See
 * RecaptureService.
 */
class RecapturePermit extends Model
{
    use BelongsToTenant, HasUuids;

    public const DETAILS = 'DETAILS';

    public const PHOTO = 'PHOTO';

    public const FINGERPRINTS = 'FINGERPRINTS';

    public const PARTS = [self::DETAILS, self::PHOTO, self::FINGERPRINTS];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scope' => 'array',
            'done' => 'array',
            'granted_at' => 'datetime',
            'expires_at' => 'datetime',
            'closed_at' => 'datetime',
            'self_granted' => 'boolean',
        ];
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    /** Open, and not yet expired. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('closed_at')->where('expires_at', '>', now());
    }

    public function isActive(): bool
    {
        return $this->closed_at === null && $this->expires_at->isFuture();
    }

    /** Whether this part may still be redone under this permit. */
    public function allows(string $part): bool
    {
        return $this->isActive() && in_array($part, $this->scope ?? [], true);
    }
}
