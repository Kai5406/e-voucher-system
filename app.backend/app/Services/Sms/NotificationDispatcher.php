<?php

namespace App\Services\Sms;

use App\Contracts\SmsGateway;
use App\Enums\MessageChannel;
use App\Jobs\DeliverOutboxMessageJob;
use App\Models\OutboxMessage;
use App\Support\Sms\SmsTriggerCatalog;
use Illuminate\Support\Facades\Log;

/**
 * The entry point domain code uses to send any notification, on any channel.
 *
 * Everything above the transport lives here: recipient validation, the master
 * on/off switch, and the decision to queue rather than send inline. Domain
 * services depend on this class, never on {@see SmsGateway} or the mailer
 * directly — a redemption must not fail, or even slow down, because a carrier
 * or an SMTP host is having a bad afternoon.
 *
 * Queueing means writing an outbox row, in the caller's transaction. If the
 * business event rolls back, the intent to notify rolls back with it, and no
 * beneficiary is told about a voucher that no longer exists.
 */
class NotificationDispatcher
{
    public function __construct(private readonly OutboxService $outbox) {}

    /**
     * Queue a message for a trigger.
     *
     * @param  string  $templateCode  A trigger code from {@see SmsTriggerCatalog}
     * @param  array<string, string|int|float|null>  $variables  Values for the trigger's placeholders
     * @return OutboxMessage|null The queued row, or null when the message was
     *                            dropped before it got that far (no usable
     *                            number, SMS switched off) — the reason is in
     *                            the sms log channel.
     */
    public function send(
        ?string $to,
        string $templateCode,
        array $variables = [],
        ?string $correlationType = null,
        ?string $correlationId = null,
        ?string $language = null,
        MessageChannel $channel = MessageChannel::SMS,
    ): ?OutboxMessage {
        if (! config('sms.enabled')) {
            Log::channel('sms')->info('Notifications suppressed — sms.enabled is false', [
                'template' => $templateCode,
                'channel' => $channel->value,
            ]);

            return null;
        }

        $recipient = $this->recipientFor($to, $channel);

        if ($recipient === null) {
            // Common in practice: FISP registers carry blanks and five-digit
            // typos. Never throw — a bad address must not block the voucher
            // issue or redemption that triggered the message.
            //
            // But never silently skip either. This used to log and return, and
            // a beneficiary whose number was mistyped was issued a voucher,
            // never told, and left invisible until they walked to a shop. The
            // row below is what makes that countable on the notifications
            // dashboard instead of buried in a log file nobody opens.
            Log::channel('sms')->warning('Notification unreachable — no usable recipient', [
                'template' => $templateCode,
                'channel' => $channel->value,
                'raw' => $to,
                'correlation_id' => $correlationId,
            ]);

            return $this->outbox->recordUnreachable(
                templateCode: $templateCode,
                rawRecipient: $to,
                variables: $variables,
                correlationType: $correlationType,
                correlationId: $correlationId,
                language: $language,
                channel: $channel,
            );
        }

        $message = $this->outbox->enqueue(
            templateCode: $templateCode,
            recipient: $recipient,
            variables: $variables,
            correlationType: $correlationType,
            correlationId: $correlationId,
            language: $language,
            channel: $channel,
        );

        // Latency-sensitive triggers get pushed to a worker as well as sitting
        // in the outbox. Dispatched after commit so the worker cannot pick up a
        // row the caller's transaction has not written yet.
        if (in_array($templateCode, (array) config('outbox.immediate_triggers', []), true)) {
            DeliverOutboxMessageJob::dispatch($message->getKey())->afterCommit();
        }

        return $message;
    }

    /**
     * Validate and canonicalise a recipient for its channel.
     *
     * Phone numbers get normalised; email addresses only get checked. Running a
     * digit-stripping normaliser over an address would silently mangle it.
     */
    private function recipientFor(?string $to, MessageChannel $channel): ?string
    {
        if ($channel === MessageChannel::EMAIL) {
            $address = trim((string) $to);

            return filter_var($address, FILTER_VALIDATE_EMAIL) === false ? null : $address;
        }

        return $this->normalize($to);
    }

    /**
     * Normalise a locally-captured number to E.164, or null if it cannot be one.
     *
     * Field staff enter "0888 123 456", "265888123456", "+265888123456", and
     * every punctuation variant in between. Gateways accept exactly one of
     * those, so normalise here rather than at each call site.
     */
    public function normalize(?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $countryCode = (string) config('sms.country_code', '265');
        $nationalPrefix = (string) config('sms.national_prefix', '0');

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, $countryCode)) {
            // Already international: 265888123456, with or without a leading +.
            $national = substr($digits, strlen($countryCode));
        } elseif ($nationalPrefix !== '' && str_starts_with($digits, $nationalPrefix)) {
            // Local trunk form: 0888123456.
            $national = substr($digits, strlen($nationalPrefix));
        } else {
            // Bare subscriber number: 888123456.
            $national = $digits;
        }

        // Malawi mobile subscriber numbers are nine digits. Anything shorter is
        // a truncated entry and anything longer is two numbers run together —
        // both would be billed and then silently discarded by the carrier.
        if (strlen($national) !== 9) {
            return null;
        }

        return '+'.$countryCode.$national;
    }
}
