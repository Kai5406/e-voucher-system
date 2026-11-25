<?php

namespace App\Services\Sms;

use App\Contracts\SmsGateway;
use App\Enums\SmsDeliveryStatus;
use App\Models\SmsLog;
use App\Services\Sms\Concerns\ParsesSmsCost;
use App\Support\Sms\SmsDeliveryReceipt;
use App\Support\Sms\SmsSendResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Shared spine for every {@see SmsGateway} driver.
 *
 * The audit trail is the part that must NOT vary by gateway — an investigator
 * reading sms_logs a season later should not be able to tell which provider
 * carried a message except by the `gateway` column. So this class owns the log
 * row for the whole lifecycle (opened before transmission so a crash still
 * leaves evidence, closed with the outcome either way) and drivers implement
 * transport only, via {@see transmit()}.
 *
 * Delivery-receipt handling stays abstract because it is genuinely
 * gateway-specific: providers disagree on payload shape, status vocabulary, and
 * whether a status-lookup API exists at all.
 */
abstract class BaseSmsGateway implements SmsGateway
{
    use ParsesSmsCost;

    /**
     * Hand the message to the provider. Implementations must not throw for
     * ordinary provider refusals — return {@see SmsSendResult::rejected()} so
     * the reason lands on the audit row. Transport exceptions may propagate;
     * {@see sendSms()} catches and records them.
     */
    abstract protected function transmit(string $to, string $message): SmsSendResult;

    /** @var list<string> values to mask in anything this gateway keeps */
    protected array $secrets = [];

    /**
     * Whether this send may keep secrets readable. Never, except where a
     * driver says so for a reason it can defend.
     */
    protected function showsSecrets(): bool
    {
        return false;
    }

    /**
     * The message as it may be stored or logged: every secret replaced.
     */
    protected function redact(string $message): string
    {
        foreach ($this->secrets as $secret) {
            $message = str_replace((string) $secret, str_repeat('•', mb_strlen((string) $secret)), $message);
        }

        return $message;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function sendSms(string $to, string $message, ?string $templateCode = null, array $context = []): ?string
    {
        // Secrets in this message (a PIN) are masked in everything kept
        // below: the log file, the sms_logs row, and the log driver's line.
        // Only transmit() sees the real text.
        $this->secrets = $this->showsSecrets()
            ? []
            : array_values(array_filter((array) ($context['secrets'] ?? [])));

        Log::channel('sms')->info('Sending SMS', [
            'gateway' => $this->name(),
            'to' => $to,
            'template' => $templateCode,
            'message_preview' => mb_substr($this->redact($message), 0, 50),
        ]);

        // Open the audit row up-front so a crash mid-send still leaves evidence
        // that we attempted to notify this beneficiary.
        $log = SmsLog::create([
            'recipient' => $to,
            'message' => $this->redact($message),
            'template_code' => $templateCode,
            'gateway' => $this->name(),
            'status' => 'PENDING',
            'delivery_status' => SmsDeliveryStatus::PENDING,
            'voucher_id' => $context['voucher_id'] ?? null,
            'farmer_id' => $context['farmer_id'] ?? null,
            'created_at' => now(),
        ]);

        try {
            $result = $this->transmit($to, $message);
        } catch (\Throwable $e) {
            Log::channel('sms')->error('SMS transport error', [
                'gateway' => $this->name(),
                'to' => $to,
                'error' => $e->getMessage(),
            ]);

            $log->update([
                'status' => 'ERROR: '.mb_substr($e->getMessage(), 0, 200),
                'delivery_status' => SmsDeliveryStatus::FAILED,
                'failure_reason' => mb_substr($e->getMessage(), 0, 240),
            ]);

            return null;
        }

        if (! $result->accepted) {
            Log::channel('sms')->warning('SMS rejected by gateway', [
                'gateway' => $this->name(),
                'to' => $to,
                'reason' => $result->failureReason,
            ]);

            $log->update([
                'status' => 'FAILED: '.mb_substr((string) $result->failureReason, 0, 200),
                'status_code' => $result->statusCode,
                'delivery_status' => SmsDeliveryStatus::FAILED,
                'failure_reason' => mb_substr((string) $result->failureReason, 0, 240),
            ]);

            return null;
        }

        [$currency, $costValue] = $this->parseCost($result->cost);

        $log->update([
            'message_id' => $result->messageId,
            'status' => $result->status,
            'status_code' => $result->statusCode,
            'delivery_status' => SmsDeliveryStatus::SENT,
            'cost' => $result->cost,
            'cost_value' => $costValue,
            'currency' => $currency,
        ]);

        Log::channel('sms')->info('SMS dispatched', [
            'gateway' => $this->name(),
            'message_id' => $result->messageId,
            'status' => $result->status,
            'cost' => $result->cost,
        ]);

        return $result->messageId;
    }

    /**
     * Most gateways push delivery reports and expose no status-lookup API.
     * Drivers that do expose one override this.
     */
    public function fetchDeliveryStatus(string $messageId): ?SmsDeliveryReceipt
    {
        return null;
    }

    abstract public function name(): string;

    abstract public function isConfigured(): bool;

    abstract public function parseDeliveryReceipt(Request $request): ?SmsDeliveryReceipt;
}
