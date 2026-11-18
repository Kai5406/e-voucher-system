<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One officer's PC, ready to take fingerprints for paired handsets.
 * See the remote capture migration for the whole picture.
 */
class RemoteCaptureStation extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = [];

    protected $hidden = ['pair_code'];

    protected function casts(): array
    {
        return [
            'pair_code_expires_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pairings(): HasMany
    {
        return $this->hasMany(RemoteCapturePairing::class, 'station_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(RemoteCaptureRequest::class, 'station_id');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }
}
