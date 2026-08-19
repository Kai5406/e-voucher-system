<?php

namespace App\Services\Sms;

use App\Enums\SmsDeliveryStatus;
use App\Support\Sms\SmsDeliveryReceipt;
use App\Support\Sms\SmsSendResult;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Africa's Talking SMS gateway driver.
 *
 * Talks to the version1 messaging REST API directly rather than through the
 * vendor SDK: the call is one form-encoded POST, and keeping it in-house avoids
 * pulling a dependency in for it. Sandbox vs live is selected by the configured
 * username — "sandbox" routes to the sandbox host, anything else goes live.
 */
class AfricasTalkingSmsService extends BaseSmsGateway
{
    public function name(): string
    {
        return 'africastalking';
    }

    public function isConfigured(): bool
    {
        return filled(config('africastalking.api_key'))
            && filled(config('africastalking.username'));
    }

    protected function transmit(string $to, string $message): SmsSendResult
    {
        $payload = [
            'username' => (string) config('africastalking.username'),
            'to' => $to,
            'message' => $message,
        ];

        // An unapproved sender ID is rejected at submission, so only send the
        // field when one is actually configured.
        $from = config('africastalking.from');
        if (filled($from)) {
            $payload['from'] = (string) $from;
        }

        $response = Http::withHeaders(['apiKey' => (string) config('africastalking.api_key')])
            ->timeout((int) config('sms.africastalking.timeout', 15))
            ->acceptJson()
            ->asForm()
            ->post($this->endpoint(), $payload);

        if ($response->failed()) {
            return SmsSendResult::rejected(
                failureReason: $this->extractError($response->json(), $response->body()),
                statusCode: $response->status(),
            );
        }

        $recipients = data_get($response->json(), 'SMSMessageData.Recipients', []);

        if (empty($recipients)) {
            // AT reports "no recipients" for an invalid number, an unapproved
            // sender ID, or an empty account balance — the human-readable
            // explanation is in the summary Message field.
            return SmsSendResult::rejected(
                failureReason: (string) data_get($response->json(), 'SMSMessageData.Message', 'No recipients returned'),
            );
        }

        $recipient = $recipients[0];
        $status = $recipient['status'] ?? null;

        // AT status codes in the 100s mean accepted; 4xx/5xx mean refused.
        $statusCode = isset($recipient['statusCode']) ? (int) $recipient['statusCode'] : null;
        if ($statusCode !== null && $statusCode >= 200) {
            return SmsSendResult::rejected(
                failureReason: (string) ($status ?: 'Rejected with status code '.$statusCode),
                status: $status,
                statusCode: $statusCode,
            );
        }

        return SmsSendResult::accepted(
            messageId: $recipient['messageId'] ?? null,
            status: $status,
            statusCode: $statusCode,
            cost: $recipient['cost'] ?? null,
        );
    }

    /**
     * Map an Africa's Talking delivery-report callback to a normalized receipt.
     *
     * AT POSTs: id, status (Success/Sent/Submitted/Buffered/Rejected/Failed),
     * phoneNumber, networkCode, failureReason, retryCount. Register the callback
     * URL in the AT dashboard under Delivery Reports.
     */
    public function parseDeliveryReceipt(Request $request): ?SmsDeliveryReceipt
    {
        $messageId = $request->input('id');
        $status = $request->input('status');

        if (blank($messageId) || blank($status)) {
            return null;
        }

        $mapped = $this->mapStatus((string) $status);
        if ($mapped === null) {
            return null;
        }

        $failureReason = $request->input('failureReason');

        return new SmsDeliveryReceipt(
            messageId: (string) $messageId,
            status: $mapped,
            reason: $mapped->isFailure() ? ($failureReason ?: (string) $status) : null,
            recipient: $request->input('phoneNumber'),
            occurredAt: Carbon::now(),
            raw: $request->all(),
        );
    }

    /**
     * Map an Africa's Talking delivery status onto the normalized lifecycle.
     */
    private function mapStatus(string $status): ?SmsDeliveryStatus
    {
        return match (strtolower($status)) {
            'success' => SmsDeliveryStatus::DELIVERED,
            'sent', 'submitted', 'buffered' => SmsDeliveryStatus::SENT,
            'rejected' => SmsDeliveryStatus::REJECTED,
            'failed' => SmsDeliveryStatus::FAILED,
            'expired' => SmsDeliveryStatus::EXPIRED,
            default => null,
        };
    }

    /**
     * Sandbox and live share a payload shape but not a host; the username is
     * the switch, exactly as the vendor SDK does it.
     */
    private function endpoint(): string
    {
        $key = config('africastalking.username') === 'sandbox' ? 'sandbox' : 'live';

        return (string) config("africastalking.endpoints.{$key}");
    }

    /**
     * Pull the most useful error string out of a failed HTTP response.
     */
    private function extractError(mixed $json, string $body): string
    {
        return (string) (
            data_get($json, 'SMSMessageData.Message')
            ?? data_get($json, 'errorMessage')
            ?? data_get($json, 'message')
            ?? $body
        );
    }
}
