<?php

namespace App\Services\Sms;

use App\Enums\SmsDeliveryStatus;
use App\Support\Sms\SmsDeliveryReceipt;
use App\Support\Sms\SmsSendResult;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * MeTicket SMS gateway driver (Airtel + TNM Malawi).
 *
 * A local REST gateway whose send and status responses deliberately mirror the
 * Africa's Talking shape (SMSMessageData.Recipients). It auto-routes each number
 * to the correct carrier by prefix, which matters here: FISP beneficiaries are
 * split across both Malawian networks and a single international aggregator
 * bills more per message than the local interconnect does.
 *
 * Unlike Africa's Talking it also exposes a status-lookup endpoint, so
 * {@see fetchDeliveryStatus()} is implemented and a missed webhook is
 * recoverable by polling.
 */
class MeTicketSmsService extends BaseSmsGateway
{
    public function name(): string
    {
        return 'meticket';
    }

    public function isConfigured(): bool
    {
        return filled(config('sms.meticket.api_key'));
    }

    protected function transmit(string $to, string $message): SmsSendResult
    {
        $response = $this->client()->post($this->endpoint('/api/messaging/send'), [
            'to' => $to,
            'from' => config('sms.meticket.from'),
            'message' => $message,
        ]);

        if ($response->failed()) {
            $reason = data_get($response->json(), 'error')
                ?? data_get($response->json(), 'message')
                ?? $response->body();

            return SmsSendResult::rejected(
                failureReason: (string) $reason,
                statusCode: $response->status(),
            );
        }

        $recipients = data_get($response->json(), 'SMSMessageData.Recipients', []);

        if (empty($recipients)) {
            return SmsSendResult::rejected(
                failureReason: (string) data_get($response->json(), 'SMSMessageData.Message', 'No recipients returned'),
            );
        }

        $recipient = $recipients[0];

        return SmsSendResult::accepted(
            messageId: $recipient['messageId'] ?? null,
            status: $recipient['status'] ?? null,
            statusCode: isset($recipient['statusCode']) ? (int) $recipient['statusCode'] : null,
            cost: $recipient['cost'] ?? null,
        );
    }

    /**
     * Map a MeTicket DLR webhook onto a normalized receipt.
     *
     * Payload shape: {"event":"dlr","messageId":"…","stat":"DELIVRD","err":"000",
     * "destAddr":"+265…","timestamp":"…"}. Inbound (MO) events are ignored.
     */
    public function parseDeliveryReceipt(Request $request): ?SmsDeliveryReceipt
    {
        if ($request->input('event') !== 'dlr') {
            return null;
        }

        $messageId = $request->input('messageId');
        $stat = $request->input('stat');

        if (blank($messageId) || blank($stat)) {
            return null;
        }

        $status = $this->mapStatus((string) $stat);
        if ($status === null) {
            return null;
        }

        return new SmsDeliveryReceipt(
            messageId: (string) $messageId,
            status: $status,
            reason: $status->isFailure() ? $this->failureReason((string) $stat, $request->input('err')) : null,
            recipient: $request->input('destAddr'),
            occurredAt: $this->parseTimestamp($request->input('timestamp')),
            raw: $request->all(),
        );
    }

    /**
     * Poll MeTicket for the current delivery status of a message.
     *
     * GET /api/messaging/:id/status returns the AT-compatible Recipients shape
     * plus sentAt/deliveredAt timestamps.
     */
    public function fetchDeliveryStatus(string $messageId): ?SmsDeliveryReceipt
    {
        try {
            $response = $this->client()->get($this->endpoint("/api/messaging/{$messageId}/status"));

            if ($response->failed()) {
                return null;
            }

            $recipient = data_get($response->json(), 'SMSMessageData.Recipients.0');
            if (! is_array($recipient) || blank($recipient['status'] ?? null)) {
                return null;
            }

            $status = $this->mapStatus((string) $recipient['status']);
            if ($status === null) {
                return null;
            }

            return new SmsDeliveryReceipt(
                messageId: $messageId,
                status: $status,
                reason: $status->isFailure() ? (string) $recipient['status'] : null,
                recipient: $recipient['number'] ?? null,
                occurredAt: $this->parseTimestamp($recipient['deliveredAt'] ?? $recipient['sentAt'] ?? null),
                raw: is_array($response->json()) ? $response->json() : [],
            );
        } catch (\Throwable $e) {
            Log::channel('sms')->warning('MeTicket status poll failed', [
                'message_id' => $messageId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Map a MeTicket carrier status code onto the normalized lifecycle.
     */
    private function mapStatus(string $stat): ?SmsDeliveryStatus
    {
        return match (strtoupper($stat)) {
            'DELIVRD' => SmsDeliveryStatus::DELIVERED,
            'SUBMITTED', 'ENROUTE' => SmsDeliveryStatus::SENT,
            'UNDELIV' => SmsDeliveryStatus::UNDELIVERED,
            'FAILED' => SmsDeliveryStatus::FAILED,
            'CANCELLED' => SmsDeliveryStatus::REJECTED,
            'EXPIRED' => SmsDeliveryStatus::EXPIRED,
            default => null,
        };
    }

    /**
     * Build a human-readable failure reason from the carrier status plus error code.
     */
    private function failureReason(string $stat, ?string $err): string
    {
        return $err && $err !== '000'
            ? strtoupper($stat).' (err '.$err.')'
            : strtoupper($stat);
    }

    /**
     * Parse an ISO-8601 timestamp, tolerating nulls and malformed values.
     */
    private function parseTimestamp(?string $timestamp): ?Carbon
    {
        if (blank($timestamp)) {
            return null;
        }

        try {
            return Carbon::parse($timestamp);
        } catch (\Throwable) {
            return null;
        }
    }

    private function client(): PendingRequest
    {
        return Http::withHeaders(['Authorization' => 'ApiKey '.config('sms.meticket.api_key')])
            ->timeout((int) config('sms.meticket.timeout', 15))
            ->acceptJson();
    }

    private function endpoint(string $path): string
    {
        return rtrim((string) config('sms.meticket.base_url'), '/').$path;
    }
}
