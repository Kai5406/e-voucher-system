<?php

namespace App\Support\Sms;

use App\Contracts\SmsGateway;
use App\Enums\SmsDeliveryStatus;
use App\Services\Sms\SmsDeliveryService;
use Carbon\CarbonInterface;

/**
 * Gateway-agnostic delivery receipt.
 *
 * Produced by {@see SmsGateway::parseDeliveryReceipt()} (from a DLR webhook) or
 * {@see SmsGateway::fetchDeliveryStatus()} (from a status poll), then applied
 * uniformly by {@see SmsDeliveryService}.
 */
final readonly class SmsDeliveryReceipt
{
    /**
     * @param  string  $messageId  Provider message ID — matches sms_logs.message_id
     * @param  SmsDeliveryStatus  $status  Normalized delivery status
     * @param  string|null  $reason  Human-readable failure reason, when failed
     * @param  string|null  $recipient  Destination number, when the gateway reports it
     * @param  CarbonInterface|null  $occurredAt  When the carrier reported this status
     * @param  array<string, mixed>  $raw  The untouched provider payload, for audit
     */
    public function __construct(
        public string $messageId,
        public SmsDeliveryStatus $status,
        public ?string $reason = null,
        public ?string $recipient = null,
        public ?CarbonInterface $occurredAt = null,
        public array $raw = [],
    ) {}
}
