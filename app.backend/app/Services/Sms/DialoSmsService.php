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
 * Dialo SMS gateway driver: the Ministry's own SAPP II gateway.
 *
 * One JSON POST to /api/sms/messages with a bearer token. The gateway picks
 * the carrier from the number and answers with the message resource:
 * {"data":{"id":"…","status":"submitted","cost_minor":0,"currency":"MWK",…}}.
 * The same resource is readable at /api/sms/messages/{id}, with its delivery
 * reports, so {@see fetchDeliveryStatus()} is implemented.
 */
class DialoSmsService extends BaseSmsGateway
{
    public function name(): string
    {
        return 'dialo';
    }

    public function isConfigured(): bool
    {
        return filled(config('sms.dialo.api_key'));
    }

    protected function transmit(string $to, string $message): SmsSendResult
    {
        $response = $this->client()->post($this->endpoint('/api/sms/messages'), array_filter([
            'to' => $to,
            'body' => $message,
            'sender' => config('sms.dialo.sender'),
        ], filled(...)));

        if ($response->failed()) {
            $reason = data_get($response->json(), 'message')
                ?? data_get($response->json(), 'error')
                ?? $response->body();

            return SmsSendResult::rejected(
                failureReason: (string) $reason,
                statusCode: $response->status(),
            );
        }

        $data = data_get($response->json(), 'data');

        if (! is_array($data) || blank($data['id'] ?? null)) {
            return SmsSendResult::rejected(
                failureReason: 'Dialo returned no message id',
                statusCode: $response->status(),
            );
        }

        if (strtolower((string) ($data['status'] ?? '')) === 'failed') {
            return SmsSendResult::rejected(
                failureReason: (string) ($data['failed_reason'] ?? 'failed'),
                status: 'failed',
                statusCode: $response->status(),
            );
        }

        return SmsSendResult::accepted(
            messageId: (string) $data['id'],
            status: $data['status'] ?? null,
            statusCode: $response->status(),
            cost: $this->cost($data),
        );
    }

    /**
     * Map a Dialo callback onto a normalized receipt. The callback carries the
     * message resource, bare or wrapped in "data".
     */
    public function parseDeliveryReceipt(Request $request): ?SmsDeliveryReceipt
    {
        $data = $request->input('data', $request->all());

        return is_array($data) ? $this->receiptFrom($data) : null;
    }

    /**
     * Read the message back from Dialo, for when a callback never came.
     */
    public function fetchDeliveryStatus(string $messageId): ?SmsDeliveryReceipt
    {
        try {
            $response = $this->client()->get($this->endpoint('/api/sms/messages/'.rawurlencode($messageId)));

            if ($response->failed()) {
                return null;
            }

            $data = data_get($response->json(), 'data');

            return is_array($data) ? $this->receiptFrom($data) : null;
        } catch (\Throwable $e) {
            Log::channel('sms')->warning('Dialo status poll failed', [
                'message_id' => $messageId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function receiptFrom(array $data): ?SmsDeliveryReceipt
    {
        if (blank($data['id'] ?? null) || blank($data['status'] ?? null)) {
            return null;
        }

        $status = $this->mapStatus((string) $data['status']);
        if ($status === null) {
            return null;
        }

        return new SmsDeliveryReceipt(
            messageId: (string) $data['id'],
            status: $status,
            reason: $status->isFailure() ? (string) ($data['failed_reason'] ?? $data['status']) : null,
            recipient: $data['destination_msisdn'] ?? null,
            occurredAt: $this->parseTimestamp($data['delivered_at'] ?? $data['failed_at'] ?? $data['submitted_at'] ?? null),
            raw: $data,
        );
    }

    private function mapStatus(string $status): ?SmsDeliveryStatus
    {
        return match (strtolower($status)) {
            'queued', 'pending' => SmsDeliveryStatus::PENDING,
            'submitted', 'sent', 'enroute' => SmsDeliveryStatus::SENT,
            'delivered', 'delivrd' => SmsDeliveryStatus::DELIVERED,
            'undelivered', 'undeliv' => SmsDeliveryStatus::UNDELIVERED,
            'failed' => SmsDeliveryStatus::FAILED,
            'rejected', 'cancelled' => SmsDeliveryStatus::REJECTED,
            'expired' => SmsDeliveryStatus::EXPIRED,
            default => null,
        };
    }

    /**
     * "MWK 20.00" from the minor units and currency Dialo returns.
     *
     * @param  array<string, mixed>  $data
     */
    private function cost(array $data): ?string
    {
        if (! isset($data['cost_minor']) || ! is_numeric($data['cost_minor'])) {
            return null;
        }

        return trim(($data['currency'] ?? '').' '.number_format(((int) $data['cost_minor']) / 100, 2, '.', ''));
    }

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
        return Http::withToken((string) config('sms.dialo.api_key'))
            ->timeout((int) config('sms.dialo.timeout', 15))
            ->acceptJson()
            ->asJson();
    }

    private function endpoint(string $path): string
    {
        return rtrim((string) config('sms.dialo.base_url'), '/').$path;
    }
}
