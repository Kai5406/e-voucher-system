<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The server's record that every member of a shared voucher number passed
 * their own check at one counter, a moment ago. See PairPassService.
 */
class RedemptionPairPass extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'voucher_ids' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function covers(string $voucherId): bool
    {
        return in_array($voucherId, $this->voucher_ids ?? [], true);
    }

    public function isLive(): bool
    {
        return $this->expires_at->isFuture();
    }
}
