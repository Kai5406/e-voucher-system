<?php

namespace App\Jobs;

use App\Models\OutboxMessage;
use App\Services\Sms\OutboxService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pushes one outbox message immediately, for triggers where a minute of
 * scheduler latency is too long — a sign-in code, chiefly.
 *
 * This is an accelerator, not the delivery path. If no worker is running, or
 * this job dies, the scheduled processor still picks the message up: it is
 * sitting in the outbox in a retryable state either way. That is why there are
 * no retries here — a failure is already covered by the sweep, and a retrying
 * job would race it.
 */
class DeliverOutboxMessageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $outboxMessageId) {}

    public function handle(OutboxService $outbox): void
    {
        $message = OutboxMessage::find($this->outboxMessageId);

        if ($message === null || ! config('outbox.enabled', true)) {
            return;
        }

        // Too old to be worth sending. Checked here as well as in the
        // processor's `due()` scope, because this job does not go through that
        // scope — it was handed an id and would otherwise deliver whatever it
        // finds.
        //
        // It bites when the queue worker has been down. The jobs keep piling
        // up in the queue table, and the moment a worker starts it runs all of
        // them: sign-in codes from yesterday's logins, going out to people who
        // are not signing in. Those read as somebody else trying to get into
        // the account, which is the one message this platform must not send by
        // accident.
        //
        // Declining rather than retiring the row: the sweep in
        // `OutboxService::sweepStale()` records the decision properly, with
        // the age and one audit row per run. Two places writing the same state
        // would double-count it.
        if ($message->hasGoneStale()) {
            return;
        }

        // Lost the race with the scheduled processor — it owns this one now.
        if (! $outbox->claim($message)) {
            return;
        }

        $outbox->deliver($message, (int) config('outbox.max_attempts', 8));
    }
}
