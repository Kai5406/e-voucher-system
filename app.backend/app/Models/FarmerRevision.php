<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recaptured part of a farmer's record: what it was, what it became, who
 * did it and under which permit. Never an image or a template; for those the
 * row keeps size, hash, quality and when they were taken.
 */
class FarmerRevision extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<RecapturePermit, $this> */
    public function permit(): BelongsTo
    {
        return $this->belongsTo(RecapturePermit::class, 'recapture_permit_id');
    }
}
