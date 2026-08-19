<?php

namespace App\Models;

use App\Enums\TwoFactorChannel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'channel',
    'destination',
    'code_hash',
    'device_id',
    'attempts',
    'expires_at',
    'consumed_at',
    'ip',
    'user_agent',
])]
#[Hidden(['code_hash'])]
class LoginChallenge extends Model
{
    use HasUuids;

    /**
     * How many wrong codes are tolerated before the challenge is dead and the
     * user has to start over. Low on purpose: six digits is a million
     * combinations, and an attacker who already has the password only needs
     * volume. Five tries makes brute force useless while leaving room for a
     * genuine mistype.
     */
    public const MAX_ATTEMPTS = 5;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => TwoFactorChannel::class,
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isConsumed(): bool
    {
        return $this->consumed_at !== null;
    }

    public function isExhausted(): bool
    {
        return $this->attempts >= self::MAX_ATTEMPTS;
    }

    /**
     * Whether this challenge can still be answered.
     */
    public function isPending(): bool
    {
        return ! $this->isConsumed() && ! $this->isExpired() && ! $this->isExhausted();
    }
}
