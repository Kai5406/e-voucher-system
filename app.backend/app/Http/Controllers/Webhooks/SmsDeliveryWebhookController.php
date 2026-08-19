<?php

namespace App\Http\Controllers\Webhooks;

use App\Contracts\SmsGateway;
use App\Http\Controllers\Controller;
use App\Services\Sms\SmsDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Single delivery-receipt (DLR) endpoint for every SMS gateway.
 *
 * Each provider points its callback at /api/webhooks/sms/{gateway} (or
 * /api/webhooks/sms for whichever is active). The matching {@see SmsGateway}
 * driver maps its own payload into a normalized receipt, which
 * {@see SmsDeliveryService} then persists — so no provider gets bespoke
 * plumbing here, and adding one means writing a driver, not a controller.
 *
 * The route is deliberately unauthenticated: providers post from their own
 * infrastructure with no credential we can pre-share. That is safe because the
 * endpoint is not a write primitive — a receipt can only move the delivery
 * state of a message ID we already issued, and an unknown ID is logged and
 * discarded. It carries no voucher, money, or identity effect.
 */
class SmsDeliveryWebhookController extends Controller
{
    public function __construct(private readonly SmsDeliveryService $deliveries) {}

    public function handle(Request $request, ?string $gateway = null): JsonResponse
    {
        // The payload is logged truncated. This endpoint is unauthenticated, so
        // whatever arrives is attacker-controllable, and writing it verbatim
        // turns 120 requests a minute into an unbounded write to a log file
        // kept for 400 days. Enough is kept to debug a real provider payload.
        $payload = json_encode($request->all()) ?: '';

        Log::channel('sms')->info('SMS delivery webhook received', [
            'ip' => $request->ip(),
            'gateway' => $gateway,
            'payload' => mb_strimwidth($payload, 0, 2000, '…(truncated)'),
        ]);

        $driver = $this->resolveGateway($gateway);

        if ($driver === null) {
            return response()->json(['status' => 'REJECTED', 'reason' => 'UNKNOWN_GATEWAY'], 404);
        }

        $receipt = $driver->parseDeliveryReceipt($request);

        if ($receipt === null) {
            // Not a DLR we recognise (an inbound-SMS event, a health probe).
            // Accept without acting — a 4xx here makes providers retry forever.
            return response()->json(['status' => 'IGNORED', 'reason' => 'UNRECOGNISED_PAYLOAD'], 202);
        }

        $matched = $this->deliveries->apply($receipt);

        return response()->json([
            'status' => $matched ? 'OK' : 'UNMATCHED',
            'messageId' => $receipt->messageId,
            'delivery_status' => $receipt->status->value,
        ]);
    }

    /**
     * Resolve a driver by slug (defaulting to the active gateway) through the
     * one config('sms.drivers') registry.
     */
    private function resolveGateway(?string $gateway): ?SmsGateway
    {
        $name = $gateway ?? config('sms.gateway');
        $class = config('sms.drivers')[$name] ?? null;

        return $class ? app($class) : null;
    }
}
