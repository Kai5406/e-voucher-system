<?php

namespace App\Services\Sms;

use App\Services\SettingsService;
use App\Support\Sms\SmsDeliveryReceipt;
use App\Support\Sms\SmsSendResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Null-transport driver: writes the message to the `sms` log channel and the
 * sms_logs table but sends nothing.
 *
 * This is the default gateway so a fresh checkout, a CI run, or a demo against
 * seeded data never spends airtime — and never texts a real farmer whose number
 * happens to be in the fixture set. Point SMS_GATEWAY at a real driver to send.
 */
class LogSmsService extends BaseSmsGateway
{
    public function name(): string
    {
        return 'log';
    }

    /**
     * Always ready — there is nothing to configure.
     */
    public function isConfigured(): bool
    {
        return true;
    }

    /**
     * With this driver the log is the phone: nothing is sent, so a PIN that
     * is masked here exists nowhere. An office may turn on showing it (the
     * demo office does), and only someone holding notifications.show_pins
     * may change that. Every real gateway ignores the setting.
     */
    protected function showsSecrets(): bool
    {
        return app(SettingsService::class)->showPinsInLog();
    }

    protected function transmit(string $to, string $message): SmsSendResult
    {
        // A synthetic ID keeps the DLR correlation column populated, so the
        // sms_logs UI renders identically whichever driver is active.
        $messageId = 'log_'.Str::lower(Str::random(20));

        Log::channel('sms')->info('SMS (not sent — log driver)', [
            'to' => $to,
            // Masked: with this driver the log IS the delivery, and a PIN in
            // a log file on the server is a PIN anybody with a shell holds.
            'message' => $this->redact($message),
            'message_id' => $messageId,
        ]);

        return SmsSendResult::accepted(
            messageId: $messageId,
            status: 'Success',
            statusCode: 101,
            cost: 'MWK 0.00',
        );
    }

    /**
     * No transport, so no delivery reports.
     */
    public function parseDeliveryReceipt(Request $request): ?SmsDeliveryReceipt
    {
        return null;
    }
}
