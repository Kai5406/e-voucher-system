<?php

namespace App\Contracts;

use App\Models\SmsLog;
use App\Providers\AppServiceProvider;
use App\Support\Sms\SmsDeliveryReceipt;
use Illuminate\Http\Request;

/**
 * Driver contract for an outbound SMS gateway.
 *
 * Implementations encapsulate everything gateway-specific — transport,
 * authentication, sender-ID handling, send-response parsing, and
 * delivery-receipt (DLR) mapping — while persisting a uniform {@see SmsLog}
 * audit row. Callers (the send job, the DLR webhook, `sms:test`) depend only on
 * this interface, never on a concrete gateway.
 *
 * The active driver is resolved from config('sms.gateway') (mapped through
 * config('sms.drivers')) in {@see AppServiceProvider}. To add a gateway:
 * implement this interface and register its slug in config('sms.drivers').
 */
interface SmsGateway
{
    /**
     * The driver's stable slug — matches a key in config('sms.drivers') and is
     * stored on sms_logs.gateway so delivery reconciliation can re-resolve it.
     */
    public function name(): string;

    /**
     * Send an SMS to a single recipient.
     *
     * @param  string  $to  Recipient phone number in E.164 form (e.g. +265888123456)
     * @param  string  $message  Rendered message body
     * @param  string|null  $templateCode  Optional — stored in sms_logs for audit
     * @param  array<string, mixed>  $context  Optional correlation data persisted on
     *                                         the log row (voucher_id, farmer_id) so
     *                                         an investigator can tie a message back
     *                                         to the event that caused it.
     * @return string|null Provider message ID, or null on failure
     */
    public function sendSms(string $to, string $message, ?string $templateCode = null, array $context = []): ?string;

    /**
     * Whether this gateway has the credentials required to send.
     */
    public function isConfigured(): bool;

    /**
     * Map an inbound delivery-receipt (DLR) webhook request to a normalized
     * receipt, or null when the payload is not a DLR this driver recognizes.
     */
    public function parseDeliveryReceipt(Request $request): ?SmsDeliveryReceipt;

    /**
     * Poll the gateway for the current delivery status of a sent message.
     *
     * Returns null when the gateway exposes no status-lookup API (Africa's
     * Talking is delivery-report push-only); such gateways rely solely on the
     * DLR webhook. Callers must treat null as "unknown — leave unchanged".
     */
    public function fetchDeliveryStatus(string $messageId): ?SmsDeliveryReceipt;
}
