<?php

namespace App\Services\Sms;

use App\Models\AuditEvent;
use App\Models\SmsLog;
use App\Services\Auditor;
use App\Support\Sms\SmsDeliveryReceipt;
use Illuminate\Support\Facades\Log;

/**
 * Applies a normalized {@see SmsDeliveryReceipt} to our records, regardless of
 * which gateway produced it. Both the DLR webhook and any status poll funnel
 * through here, so delivery state has exactly one persistence path.
 */
class SmsDeliveryService
{
    /**
     * Apply a delivery receipt to the matching sms_logs row.
     *
     * @return bool Whether a matching row was found and updated.
     */
    public function apply(SmsDeliveryReceipt $receipt): bool
    {
        $log = SmsLog::query()
            ->where('message_id', $receipt->messageId)
            ->latest('created_at')
            ->first();

        if ($log === null) {
            Log::channel('sms')->warning('Delivery receipt for unknown message', [
                'message_id' => $receipt->messageId,
                'status' => $receipt->status->value,
            ]);

            return false;
        }

        // Terminal state already recorded — a duplicate or late-arriving receipt
        // must not walk a DELIVERED message back to SENT. Gateways do retry.
        if ($log->delivery_status?->isTerminal() && ! $receipt->status->isTerminal()) {
            return true;
        }

        $log->update([
            'delivery_status' => $receipt->status,
            'failure_reason' => $receipt->reason,
            'delivered_at' => $receipt->status->isDelivered()
                ? ($receipt->occurredAt ?? now())
                : $log->delivered_at,
        ]);

        // A failed beneficiary alert is a fraud-control gap, not just an ops
        // nuisance: the whole point of the notification is that the farmer can
        // dispute a redemption they did not make. Surface it in the audit trail.
        if ($receipt->status->isFailure()) {
            Auditor::log(
                action: 'sms.delivery_failed',
                subject: $log->voucher_id ? $log->voucher : null,
                meta: [
                    'recipient' => $log->recipient,
                    'template_code' => $log->template_code,
                    'gateway' => $log->gateway,
                    'delivery_status' => $receipt->status->value,
                    'reason' => $receipt->reason,
                ],
                outcome: AuditEvent::OUTCOME_FAILURE,
                module: 'notifications',
            );
        }

        Log::channel('sms')->info('Delivery receipt applied', [
            'message_id' => $receipt->messageId,
            'delivery_status' => $receipt->status->value,
            'reason' => $receipt->reason,
        ]);

        return true;
    }
}
