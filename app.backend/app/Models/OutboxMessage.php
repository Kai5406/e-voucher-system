<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Enums\OutboxMessageStatus;
use App\Enums\SmsLanguage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'template_code',
    'channel',
    'language',
    'recipient',
    'variables',
    'correlation_type',
    'correlation_id',
    'state',
    'attempts',
    'next_attempt_at',
    'error',
    'provider_message_id',
    'sent_at',
])]
class OutboxMessage extends Model
{
    use HasUuids;

    public const CORRELATION_VOUCHER = 'VOUCHER';

    public const CORRELATION_LOGIN_CHALLENGE = 'LOGIN_CHALLENGE';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'variables' => 'array',
            'channel' => MessageChannel::class,
            'language' => SmsLanguage::class,
            'state' => OutboxMessageStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * Messages the processor should pick up: retryable, past their backoff, and
     * still under the attempt ceiling.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeDue(Builder $query, int $maxAttempts): Builder
    {
        return $query
            ->whereIn('state', [
                OutboxMessageStatus::PENDING->value,
                OutboxMessageStatus::FAILED->value,
            ])
            ->where('attempts', '<', $maxAttempts)
            ->where(function (Builder $q): void {
                $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now());
            });
    }
}
