<?php

namespace App\Console\Commands;

use App\Contracts\SmsGateway;
use App\Services\Sms\NotificationDispatcher;
use Illuminate\Console\Command;

/**
 * Smoke-test the SMS stack end to end: credentials, sender ID, number
 * normalisation, and the gateway's send path — without needing a voucher to
 * exist. Run this before a season opens, not on the morning it does.
 */
class TestSms extends Command
{
    protected $signature = 'sms:test
                            {phone : Recipient number, local or E.164 (e.g. 0888123456 or +265888123456)}
                            {--message= : Custom message body}
                            {--gateway= : Force a gateway for this run (africastalking|meticket|log)}
                            {--live : Africa\'s Talking only — use AT_LIVE_USERNAME / AT_LIVE_API_KEY instead of sandbox}';

    protected $description = 'Send a test SMS through the active gateway to verify credentials and connectivity';

    public function handle(NotificationDispatcher $dispatcher): int
    {
        $message = $this->option('message')
            ?? 'E-Voucher test message. If you received this, SMS delivery is working.';

        // The container binding reads config at resolve time, so overriding here
        // is enough to redirect this one run to another gateway.
        if ($gateway = $this->option('gateway')) {
            config(['sms.gateway' => $gateway]);
        }

        $active = config('sms.gateway');

        if ($active === 'africastalking' && $this->option('live')) {
            $username = config('africastalking.live_username');
            $apiKey = config('africastalking.live_api_key');

            if (blank($username) || blank($apiKey)) {
                $this->components->error('Live credentials not set. Add AT_LIVE_USERNAME and AT_LIVE_API_KEY to .env.');

                return self::FAILURE;
            }

            config([
                'africastalking.username' => $username,
                'africastalking.api_key' => $apiKey,
                'africastalking.sandbox' => false,
            ]);
        }

        $number = $dispatcher->normalize($this->argument('phone'));

        if ($number === null) {
            $this->components->error('Could not normalise ['.$this->argument('phone').'] to E.164. Expected a 9-digit subscriber number.');

            return self::FAILURE;
        }

        /** @var SmsGateway $sms */
        $sms = app(SmsGateway::class);

        if (! $sms->isConfigured()) {
            $this->components->error("Gateway [{$active}] is not configured. Set its credentials in .env.");

            return self::FAILURE;
        }

        $this->components->info("Sending via [{$active}]");
        $this->line("  To:      {$number}");
        $this->line('  Message: '.$message);
        $this->newLine();

        // Sent inline rather than queued — the whole point of this command is to
        // see the gateway's answer, which a queued job would swallow.
        $messageId = $sms->sendSms($number, $message, 'TEST');

        if ($messageId !== null) {
            $this->components->success("Dispatched — provider message ID: {$messageId}");

            return self::SUCCESS;
        }

        $this->components->error('Send failed. Check storage/logs/sms.log or the sms_logs table for the reason.');

        return self::FAILURE;
    }
}
