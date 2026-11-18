<?php

namespace App\Services\Sms;

use App\Contracts\SmsGateway;
use App\Enums\MessageChannel;
use App\Enums\OutboxMessageStatus;
use App\Mail\TemplatedMail;
use App\Models\AuditEvent;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Services\Auditor;
use App\Support\Sms\SmsTriggerCatalog;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * The outbox: queue a message, claim it, deliver it, record what happened.
 *
 * Enqueue writes a row in the caller's transaction, so intent to notify lives
 * or dies with the business event that caused it. Delivery is a separate step
 * driven either by the scheduled processor or by an immediate job, and both go
 * through {@see claim()} so the same message is never sent twice.
 */
class OutboxService
{
    public function __construct(
        private readonly MessageTemplateService $templates,
        private readonly SmsGateway $gateway,
        private readonly SmsTriggerCatalog $triggers,
    ) {}

    /**
     * Queue a message for delivery.
     *
     * @param  array<string, string|int|float|null>  $variables
     */
    public function enqueue(
        string $templateCode,
        string $recipient,
        array $variables = [],
        ?string $correlationType = null,
        ?string $correlationId = null,
        ?string $language = null,
        MessageChannel $channel = MessageChannel::SMS,
    ): OutboxMessage {
        // A secret (a PIN) is never stored in clear, even for the minute it
        // waits here: this table is read by operators and lives in backups.
        foreach ($this->triggers->secretVariables($templateCode) as $key) {
            if (isset($variables[$key]) && $variables[$key] !== '') {
                $variables[$key] = self::SEALED.Crypt::encryptString((string) $variables[$key]);
            }
        }

        return OutboxMessage::create([
            'template_code' => $templateCode,
            'channel' => $channel,
            'language' => $language,
            'recipient' => $recipient,
            'variables' => $variables,
            'correlation_type' => $correlationType,
            'correlation_id' => $correlationId,
            'state' => OutboxMessageStatus::PENDING,
            'attempts' => 0,
        ]);
    }

    /**
     * Record a message that could not be addressed at all.
     *
     * The address is kept verbatim (truncated to the column, in full on the
     * error) because the value itself is the diagnosis: "n/a", a five-digit
     * typo, a landline. An operator reading the outbox needs to see what the
     * beneficiary's record actually says, not that something was wrong with it.
     *
     * @param  array<string, string|int|float|null>  $variables
     */
    public function recordUnreachable(
        string $templateCode,
        ?string $rawRecipient,
        array $variables = [],
        ?string $correlationType = null,
        ?string $correlationId = null,
        ?string $language = null,
        MessageChannel $channel = MessageChannel::SMS,
    ): OutboxMessage {
        $raw = trim((string) $rawRecipient);

        return OutboxMessage::create([
            'template_code' => $templateCode,
            'channel' => $channel,
            'language' => $language,
            'recipient' => $raw === '' ? '(none on record)' : mb_substr($raw, 0, 32),
            'variables' => $variables,
            'correlation_type' => $correlationType,
            'correlation_id' => $correlationId,
            'state' => OutboxMessageStatus::UNREACHABLE,
            'attempts' => 0,
            'error' => $channel === MessageChannel::EMAIL
                ? 'No valid email address on record ('.($raw === '' ? 'blank' : $raw).'). Correct the record, then re-send.'
                : 'No usable phone number on record ('.($raw === '' ? 'blank' : $raw).'). '
                    .'Expected a 9-digit Malawi subscriber number. Correct the record, then re-send.',
        ]);
    }

    /**
     * Take exclusive ownership of a message before sending it.
     *
     * The conditional UPDATE is the lock. Two workers can select the same row —
     * the scheduled processor and the immediate job routinely race on an OTP —
     * but only one transition out of a retryable state succeeds, and the loser
     * skips the message. Doing this with a read-then-write would leave a window
     * wide enough to text a beneficiary twice.
     *
     * @return bool Whether this caller now owns the message.
     */
    public function claim(OutboxMessage $message): bool
    {
        $claimed = OutboxMessage::query()
            ->whereKey($message->getKey())
            ->whereIn('state', [
                OutboxMessageStatus::PENDING->value,
                OutboxMessageStatus::FAILED->value,
            ])
            ->update([
                'state' => OutboxMessageStatus::SENDING->value,
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => now(),
            ]);

        if ($claimed === 0) {
            return false;
        }

        $message->refresh();

        return true;
    }

    /**
     * Render and send a message that this caller has already claimed.
     *
     * @return bool Whether the gateway accepted it.
     */
    public function deliver(OutboxMessage $message, int $maxAttempts): bool
    {
        // The sweep runs for every office at once. Each message is rendered
        // with its own office's wording and logged in its own office.
        return Tenancy::runAs($message->tenant_id, fn (): bool => $this->deliverInOffice($message, $maxAttempts));
    }

    private function deliverInOffice(OutboxMessage $message, int $maxAttempts): bool
    {
        [$variables, $secrets] = $this->unseal($message);

        $body = $this->templates->renderTrigger(
            $message->template_code,
            $variables,
            $message->language?->value,
        );

        if ($body === null) {
            // No template, or the trigger has been switched off. Retrying will
            // not conjure one, so stop now rather than burning the attempt
            // budget on a message that can never render.
            $this->markExhausted(
                $message,
                "No active template for trigger '{$message->template_code}'.",
            );

            return false;
        }

        $messageId = match ($message->channel) {
            MessageChannel::SMS => $this->gateway->sendSms(
                $message->recipient,
                $body,
                $message->template_code,
                $this->contextFor($message) + ['secrets' => $secrets],
            ),
            MessageChannel::EMAIL => $this->deliverEmail($message, $body),
        };

        if ($messageId === null) {
            $this->markFailed(
                $message,
                'The '.$message->channel->label().' provider did not accept the message.',
                $maxAttempts,
            );

            return false;
        }

        $message->forceFill([
            'state' => OutboxMessageStatus::SENT,
            'provider_message_id' => $messageId,
            'sent_at' => now(),
            'error' => null,
            'next_attempt_at' => null,
            // Gone once it has reached the phone: nothing here needs it again.
            'variables' => $this->wipeSecrets($message),
        ])->save();

        return true;
    }

    /**
     * Hand a message to the mailer.
     *
     * Returns a synthetic identifier rather than null on success: there is no
     * provider message ID for SMTP, but the column is what distinguishes "sent"
     * from "never left", and the outbox row must read the same whichever
     * channel carried it.
     *
     * Exceptions propagate to {@see deliver()}'s caller, which records the
     * attempt — an unreachable SMTP host is a retryable fault, not a rejection.
     */
    private function deliverEmail(OutboxMessage $message, string $body): ?string
    {
        $subject = $this->templates->renderSubject(
            $message->template_code,
            $message->variables ?? [],
            $message->language?->value,
        ) ?? config('app.name');

        Mail::to($message->recipient)->send(new TemplatedMail(
            $subject,
            $body,
            $message->template_code,
            $message->variables ?? [],
        ));

        return 'mail_'.$message->getKey();
    }

    /**
     * Record a failed attempt and schedule the next one.
     */
    public function markFailed(OutboxMessage $message, string $error, int $maxAttempts): void
    {
        $exhausted = $message->attempts >= $maxAttempts;

        if ($exhausted) {
            $this->markExhausted($message, $error);

            return;
        }

        // Exponential backoff from 30s, capped at 30 minutes. A gateway that is
        // refusing traffic is usually refusing it for minutes; retrying every
        // few seconds is how an account gets rate-limited on top of being down.
        $backoff = min(1800, 30 * (2 ** max(0, $message->attempts - 1)));

        $message->forceFill([
            'state' => OutboxMessageStatus::FAILED,
            'error' => mb_substr($error, 0, 500),
            'next_attempt_at' => now()->addSeconds($backoff),
        ])->save();

        Log::channel('sms')->warning('Outbox message failed', [
            'outbox_message_id' => $message->getKey(),
            'template' => $message->template_code,
            'attempt' => $message->attempts,
            'retry_in_seconds' => $backoff,
            'error' => $error,
        ]);
    }

    /**
     * Give up on a message and make the give-up visible.
     *
     * Audited rather than only logged: a beneficiary who was never reached
     * cannot dispute a redemption they did not make, so the failure is a
     * control gap, not just an ops statistic.
     */
    public function markExhausted(OutboxMessage $message, string $error): void
    {
        $message->forceFill([
            'state' => OutboxMessageStatus::EXHAUSTED,
            'error' => mb_substr($error, 0, 500),
            'next_attempt_at' => null,
        ])->save();

        Auditor::log(
            action: 'notification.undelivered',
            subject: null,
            meta: [
                'error' => $error,
                'outbox_message_id' => $message->getKey(),
                'template_code' => $message->template_code,
                'recipient' => $message->recipient,
                'attempts' => $message->attempts,
                'correlation_type' => $message->correlation_type,
                'correlation_id' => $message->correlation_id,
            ],
            outcome: AuditEvent::OUTCOME_FAILURE,
            module: 'notifications',
        );

        Log::channel('sms')->error('Outbox message permanently failed', [
            'outbox_message_id' => $message->getKey(),
            'template' => $message->template_code,
            'attempts' => $message->attempts,
            'error' => $error,
        ]);
    }

    /**
     * Retire every queued message that is past its trigger's freshness window.
     *
     * The step that makes pointing the platform at a real carrier safe.
     *
     * The outbox is durable on purpose: a message is queued inside the
     * transaction of the event that caused it, so intent to notify lives or
     * dies with the business fact. The cost of that durability is a backlog
     * whenever the gateway is off - and `SMS_GATEWAY=log` is the deliberate
     * local default, so the backlog is months deep by the time anybody thinks
     * about going live.
     *
     * Without this, the first scheduler tick after the switch delivers all of
     * it: voucher notices about a closed season, redemption alerts nobody can
     * now investigate, sign-in codes from logins two months ago. Real airtime,
     * and an alarming message is worse than no message.
     *
     * Swept, not deleted, and not silently skipped. The row keeps its age and
     * its reason, so "4,000 stale" is a visible statement that the gateway was
     * off for a long time - which is the fact an operator needs before they
     * decide what to re-fire by hand.
     *
     * @return int how many were retired
     */
    public function sweepStale(): int
    {
        $stale = OutboxMessage::query()->staleQueued()->get();

        if ($stale->isEmpty()) {
            return 0;
        }

        /** @var array<string, int> $byTrigger */
        $byTrigger = [];

        foreach ($stale as $message) {
            $age = $message->ageInHours();
            $byTrigger[$message->template_code] = ($byTrigger[$message->template_code] ?? 0) + 1;

            $message->forceFill([
                'state' => OutboxMessageStatus::STALE,
                'error' => sprintf(
                    'Not sent: queued %d hours ago, past the %d hour window for %s.',
                    $age,
                    $this->triggers->staleAfterHours($message->template_code),
                    $message->template_code,
                ),
                'next_attempt_at' => null,
            ])->save();
        }

        // One audit row for the run, not one per message. A sweep of four
        // thousand is a single operational fact; four thousand rows would bury
        // the log it is meant to be visible in.
        Auditor::log(
            action: 'notification.stale_swept',
            subject: null,
            meta: [
                'retired' => $stale->count(),
                'by_trigger' => $byTrigger,
                'oldest_hours' => (int) $stale->max(fn (OutboxMessage $m): int => $m->ageInHours()),
                'gateway' => config('sms.gateway'),
            ],
            module: 'notifications',
        );

        Log::channel('sms')->warning('Retired stale outbox messages', [
            'retired' => $stale->count(),
            'by_trigger' => $byTrigger,
        ]);

        return $stale->count();
    }

    /**
     * Put a dead message back in the queue by hand.
     */
    public function retry(OutboxMessage $message, ?User $actor = null): OutboxMessage
    {
        $message->forceFill([
            'state' => OutboxMessageStatus::PENDING,
            'error' => null,
            'next_attempt_at' => null,
            // Reset the counter: an operator retrying after fixing the cause
            // (topped up the account, corrected the number) wants a full budget,
            // not the one attempt left over from the original failure.
            'attempts' => 0,
        ])->save();

        Auditor::log('notification.requeued', null, [
            'outbox_message_id' => $message->getKey(),
            'template_code' => $message->template_code,
            'recipient' => $message->recipient,
        ], $actor, module: 'notifications');

        return $message;
    }

    /**
     * Queue a fresh copy of a message that was already handed to the gateway.
     *
     * Needed because the outbox and the carrier disagree about what "sent"
     * means: the outbox marks SENT the moment the gateway accepts a message,
     * and a delivery receipt hours later may still say UNDELIVERED. That
     * message cannot be retried in place — its attempt is genuinely over — so a
     * re-send is a new message carrying the same trigger and variables.
     */
    public function requeue(OutboxMessage $original, ?User $actor = null): OutboxMessage
    {
        // A PIN is not resent from here: the copy may already be wiped, and a
        // PIN that went astray must be replaced, not repeated.
        if ($this->triggers->secretVariables($original->template_code) !== []) {
            throw ValidationException::withMessages([
                'message' => 'A PIN cannot be resent from the outbox. Send the member a new PIN from their voucher instead.',
            ]);
        }

        $copy = $this->enqueue(
            templateCode: $original->template_code,
            recipient: $original->recipient,
            variables: $original->variables ?? [],
            correlationType: $original->correlation_type,
            correlationId: $original->correlation_id,
            language: $original->language?->value,
            channel: $original->channel,
        );

        Auditor::log('notification.requeued', null, [
            'outbox_message_id' => $copy->getKey(),
            'replaces_outbox_message_id' => $original->getKey(),
            'template_code' => $original->template_code,
            'recipient' => $original->recipient,
        ], $actor, module: 'notifications');

        return $copy;
    }

    /**
     * Withdraw a message that has not gone out yet.
     */
    public function cancel(OutboxMessage $message, ?User $actor = null, ?string $reason = null): OutboxMessage
    {
        $message->forceFill([
            'state' => OutboxMessageStatus::CANCELLED,
            'error' => $reason,
            'next_attempt_at' => null,
        ])->save();

        Auditor::log('notification.cancelled', null, array_filter([
            'outbox_message_id' => $message->getKey(),
            'template_code' => $message->template_code,
            'recipient' => $message->recipient,
            'reason' => $reason,
        ]), $actor, module: 'notifications');

        return $message;
    }

    /**
     * Correlation data passed down to the SMS log, so a delivery receipt
     * arriving days later can still be tied back to its voucher.
     *
     * @return array<string, mixed>
     */
    /** Marks a variable the outbox encrypted. */
    private const SEALED = 'sealed:';

    /**
     * The variables with every secret decrypted, and the secret values, so
     * the gateway can mask them in its own log.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function unseal(OutboxMessage $message): array
    {
        $variables = $message->variables ?? [];
        $secrets = [];

        foreach ($this->triggers->secretVariables($message->template_code) as $key) {
            $value = (string) ($variables[$key] ?? '');
            if (str_starts_with($value, self::SEALED)) {
                $value = Crypt::decryptString(substr($value, strlen(self::SEALED)));
                $variables[$key] = $value;
            }
            if ($value !== '') {
                $secrets[] = $value;
            }
        }

        return [$variables, $secrets];
    }

    /**
     * @return array<string, mixed>
     */
    private function wipeSecrets(OutboxMessage $message): array
    {
        $variables = $message->variables ?? [];

        foreach ($this->triggers->secretVariables($message->template_code) as $key) {
            if (array_key_exists($key, $variables)) {
                $variables[$key] = '[sent]';
            }
        }

        return $variables;
    }

    private function contextFor(OutboxMessage $message): array
    {
        if ($message->correlation_type !== OutboxMessage::CORRELATION_VOUCHER) {
            return [];
        }

        return array_filter([
            'voucher_id' => $message->correlation_id,
            'farmer_id' => $message->variables['farmer_id'] ?? null,
        ]);
    }
}
