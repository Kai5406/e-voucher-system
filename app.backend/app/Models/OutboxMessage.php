<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Enums\OutboxMessageStatus;
use App\Enums\SmsLanguage;
use App\Models\Concerns\BelongsToTenant;
use App\Support\Sms\SmsTriggerCatalog;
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
    use BelongsToTenant, HasUuids;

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
            })
            // Age is part of being due, not a separate check a caller can
            // forget. Both delivery paths - the scheduled processor and the
            // immediate job - go through this scope, and the one that gets
            // skipped is always the one that matters.
            ->freshEnough();
    }

    /**
     * Still young enough to be worth sending.
     *
     * Named `freshEnough` rather than `fresh` because Eloquent already gives
     * every model a `fresh()` that reloads it from the database, and two
     * meanings for one word in one class is a trap.
     *
     * One SQL pass over the catalog's freshness map: a CASE per trigger would
     * read worse than a short OR group, and the group also lets an unknown
     * trigger code fall to the config default instead of slipping through.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeFreshEnough(Builder $query): Builder
    {
        $windows = app(SmsTriggerCatalog::class)->staleAfterHoursMap();
        $fallback = (int) config('outbox.stale_after_hours', 168);

        return $query->where(function (Builder $outer) use ($windows, $fallback): void {
            foreach ($windows as $code => $hours) {
                $outer->orWhere(function (Builder $q) use ($code, $hours): void {
                    $q->where('template_code', $code)
                        ->where('created_at', '>', now()->subHours($hours));
                });
            }

            // A trigger the catalog no longer knows about - renamed in code
            // while rows for the old name are still queued. It gets the
            // fallback window rather than immunity.
            $outer->orWhere(function (Builder $q) use ($windows, $fallback): void {
                $q->whereNotIn('template_code', array_keys($windows))
                    ->where('created_at', '>', now()->subHours($fallback));
            });
        });
    }

    /**
     * Queued, but too old to send: what the sweep collects.
     *
     * The complement of {@see scopeFreshEnough} over the retryable states only.
     * Anything already resolved stays as it is - a SENT message is not made
     * stale by the passing of time.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeStaleQueued(Builder $query): Builder
    {
        return $query
            ->whereIn('state', [
                OutboxMessageStatus::PENDING->value,
                OutboxMessageStatus::FAILED->value,
            ])
            ->whereNot(fn (Builder $q) => $q->freshEnough());
    }

    /**
     * How long this message has been waiting, in hours.
     */
    public function ageInHours(): int
    {
        return (int) ($this->created_at?->diffInHours(now()) ?? 0);
    }

    /**
     * Whether this message is past its trigger's freshness window.
     */
    public function hasGoneStale(): bool
    {
        return $this->ageInHours()
            >= app(SmsTriggerCatalog::class)->staleAfterHours($this->template_code);
    }
}
