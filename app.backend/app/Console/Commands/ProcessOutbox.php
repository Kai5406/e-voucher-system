<?php

namespace App\Console\Commands;

use App\Contracts\SmsGateway;
use App\Enums\MessageChannel;
use App\Enums\OutboxMessageStatus;
use App\Models\OutboxMessage;
use App\Services\Sms\MessageTemplateService;
use App\Services\Sms\OutboxService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Delivers due outbox messages. Runs every minute from the scheduler.
 *
 * This is the guaranteed delivery path — the immediate job is only an
 * accelerator — so it has to be safe to run concurrently with itself and with
 * that job. Every message is claimed before it is sent.
 */
class ProcessOutbox extends Command
{
    protected $signature = 'outbox:process
                            {--batch= : Messages to process this run (default: config outbox.batch_size)}
                            {--max-attempts= : Attempts before a message is abandoned (default: config outbox.max_attempts)}
                            {--dry-run : Render and report what would be sent, without sending or consuming attempts}';

    protected $description = 'Deliver due outbox messages through the active SMS gateway';

    public function handle(OutboxService $outbox, MessageTemplateService $templates, SmsGateway $gateway): int
    {
        if (! config('outbox.enabled', true)) {
            $this->components->warn('Outbox processing is paused (OUTBOX_ENABLED=false). Messages stay queued.');

            return self::SUCCESS;
        }

        $batch = (int) ($this->option('batch') ?: config('outbox.batch_size', 100));
        $maxAttempts = (int) ($this->option('max-attempts') ?: config('outbox.max_attempts', 8));
        $dryRun = (bool) $this->option('dry-run');

        $released = $this->releaseStuck();
        if ($released > 0) {
            $this->components->warn("Released {$released} message(s) stuck in SENDING.");
        }

        // Before anything is sent, retire what is too old to send.
        //
        // This is what stops the first run after a gateway switch delivering
        // months of backlog. `due()` already excludes stale rows, so skipping
        // the sweep would not send them - it would leave them queued for ever,
        // counted as waiting, with nothing saying why they never move.
        //
        // Not on a dry run: a dry run must not change a single row, and the
        // report below says how many would be retired instead.
        if (! $dryRun) {
            $retired = $outbox->sweepStale();
            if ($retired > 0) {
                $this->components->warn(
                    "Retired {$retired} message(s) too old to send. They are kept, marked 'Too old to send'."
                );
            }
        } elseif (($wouldRetire = OutboxMessage::query()->staleQueued()->count()) > 0) {
            $this->components->warn("{$wouldRetire} message(s) would be retired as too old to send.");
        }

        // An unconfigured SMS gateway holds up SMS only. Email has its own
        // transport and no reason to wait behind a carrier we have no
        // credentials for — blocking the whole run would strand every sign-in
        // code sent to the web console.
        $smsBlocked = ! $dryRun && ! $gateway->isConfigured();

        if ($smsBlocked) {
            $this->components->warn("Gateway [{$gateway->name()}] is not configured. SMS stays queued.");
            Log::channel('sms')->warning('Outbox run skipping SMS — gateway not configured', [
                'gateway' => $gateway->name(),
            ]);
        }

        $messages = OutboxMessage::due($maxAttempts)
            ->when($smsBlocked, fn ($q) => $q->where('channel', '!=', MessageChannel::SMS->value))
            ->oldest()
            ->limit($batch)
            ->get();

        if ($messages->isEmpty()) {
            $this->components->info('Nothing due.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            return $this->reportDryRun($messages, $templates);
        }

        $sent = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($messages as $message) {
            // Another worker got there first.
            if (! $outbox->claim($message)) {
                $skipped++;

                continue;
            }

            try {
                $outbox->deliver($message, $maxAttempts) ? $sent++ : $failed++;
            } catch (\Throwable $e) {
                // One bad message must not strand the rest of the batch.
                $outbox->markFailed($message, $e->getMessage(), $maxAttempts);
                $failed++;

                Log::channel('sms')->error('Unhandled error delivering outbox message', [
                    'outbox_message_id' => $message->getKey(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->components->info("Sent {$sent}, failed {$failed}, skipped {$skipped} of {$messages->count()}.");

        Log::channel('sms')->info('Outbox run complete', [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'considered' => $messages->count(),
        ]);

        return self::SUCCESS;
    }

    /**
     * Return messages whose worker died mid-send to the queue.
     *
     * Without this a crashed process leaves messages parked in SENDING forever:
     * invisible to the due scope, never retried, never delivered.
     */
    private function releaseStuck(): int
    {
        $threshold = now()->subMinutes((int) config('outbox.stuck_after_minutes', 15));

        return OutboxMessage::query()
            ->where('state', OutboxMessageStatus::SENDING->value)
            ->where('updated_at', '<', $threshold)
            ->update([
                'state' => OutboxMessageStatus::FAILED->value,
                'error' => 'Delivery worker did not finish; released for retry.',
                'next_attempt_at' => null,
            ]);
    }

    /**
     * @param  Collection<int, OutboxMessage>  $messages
     */
    private function reportDryRun($messages, MessageTemplateService $templates): int
    {
        $this->components->warn('[DRY RUN] Nothing will be sent and no attempts consumed.');

        $rows = $messages->map(function (OutboxMessage $message) use ($templates): array {
            $body = $templates->renderTrigger(
                $message->template_code,
                $message->variables ?? [],
                $message->language?->value,
            );

            return [
                $message->template_code,
                $message->recipient,
                $body === null ? '(no active template)' : mb_substr($body, 0, 60).(mb_strlen($body) > 60 ? '…' : ''),
                $message->attempts,
            ];
        })->all();

        $this->table(['Trigger', 'Recipient', 'Body', 'Attempts'], $rows);

        return self::SUCCESS;
    }
}
