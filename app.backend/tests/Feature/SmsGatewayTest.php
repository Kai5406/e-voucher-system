<?php

use App\Contracts\SmsGateway;
use App\Enums\SmsDeliveryStatus;
use App\Models\OutboxMessage;
use App\Models\SmsLog;
use App\Services\Sms\AfricasTalkingSmsService;
use App\Services\Sms\DialoSmsService;
use App\Services\Sms\LogSmsService;
use App\Services\Sms\MeTicketSmsService;
use App\Services\Sms\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

// ── Driver resolution ────────────────────────────────────────────────────

it('resolves the gateway named in config', function () {
    config(['sms.gateway' => 'africastalking']);
    expect(app(SmsGateway::class))->toBeInstanceOf(AfricasTalkingSmsService::class);

    config(['sms.gateway' => 'meticket']);
    expect(app(SmsGateway::class))->toBeInstanceOf(MeTicketSmsService::class);

    config(['sms.gateway' => 'dialo']);
    expect(app(SmsGateway::class))->toBeInstanceOf(DialoSmsService::class);
});

it('falls back to the log driver when the configured gateway is unknown', function () {
    config(['sms.gateway' => 'not-a-real-gateway']);

    // A typo in SMS_GATEWAY must not silently route live traffic through
    // whichever driver happens to be first in the registry.
    expect(app(SmsGateway::class))->toBeInstanceOf(LogSmsService::class);
});

it('every registered driver satisfies the gateway contract', function () {
    foreach (config('sms.drivers') as $slug => $class) {
        $driver = app($class);
        expect($driver)->toBeInstanceOf(SmsGateway::class)
            ->and($driver->name())->toBe($slug);
    }
});

// ── Number normalisation ─────────────────────────────────────────────────

it('normalises Malawian numbers to E.164', function (?string $input, ?string $expected) {
    expect(app(NotificationDispatcher::class)->normalize($input))->toBe($expected);
})->with([
    'local trunk form' => ['0888123456', '+265888123456'],
    'spaced and punctuated' => ['0888 123-456', '+265888123456'],
    'international, no plus' => ['265888123456', '+265888123456'],
    'already E.164' => ['+265888123456', '+265888123456'],
    'bare subscriber number' => ['888123456', '+265888123456'],
    // Rejected rather than guessed at: a truncated number would be billed and
    // then silently discarded by the carrier.
    'too short' => ['08881234', null],
    'too long' => ['08881234567890', null],
    'empty' => ['', null],
    'null' => [null, null],
]);

// ── Africa's Talking driver ──────────────────────────────────────────────

it('records a successful Africa\'s Talking send', function () {
    config(['sms.gateway' => 'africastalking', 'africastalking.username' => 'sandbox', 'africastalking.api_key' => 'test-key']);

    Http::fake(['*' => Http::response([
        'SMSMessageData' => [
            'Message' => 'Sent to 1/1 Total Cost: MWK 20.0000',
            'Recipients' => [[
                'statusCode' => 101,
                'number' => '+265888123456',
                'status' => 'Success',
                'cost' => 'MWK 20.0000',
                'messageId' => 'ATXid_abc123',
            ]],
        ],
    ])]);

    $messageId = app(SmsGateway::class)->sendSms('+265888123456', 'Hello', 'VOUCHER_ISSUED');

    expect($messageId)->toBe('ATXid_abc123');

    $log = SmsLog::sole();
    expect($log->gateway)->toBe('africastalking')
        ->and($log->delivery_status)->toBe(SmsDeliveryStatus::SENT)
        ->and($log->message_id)->toBe('ATXid_abc123')
        ->and($log->template_code)->toBe('VOUCHER_ISSUED')
        ->and($log->cost)->toBe('MWK 20.0000')
        ->and($log->currency)->toBe('MWK')
        ->and((float) $log->cost_value)->toBe(20.0);
});

it('records the reason when Africa\'s Talking returns no recipients', function () {
    config(['sms.gateway' => 'africastalking', 'africastalking.api_key' => 'test-key']);

    Http::fake(['*' => Http::response([
        'SMSMessageData' => ['Message' => 'InsufficientBalance', 'Recipients' => []],
    ])]);

    expect(app(SmsGateway::class)->sendSms('+265888123456', 'Hello'))->toBeNull();

    $log = SmsLog::sole();
    expect($log->delivery_status)->toBe(SmsDeliveryStatus::FAILED)
        ->and($log->failure_reason)->toBe('InsufficientBalance');
});

it('treats an Africa\'s Talking 4xx status code as a rejection', function () {
    config(['sms.gateway' => 'africastalking', 'africastalking.api_key' => 'test-key']);

    Http::fake(['*' => Http::response([
        'SMSMessageData' => ['Recipients' => [[
            'statusCode' => 403,
            'status' => 'UserInBlacklist',
            'messageId' => 'None',
        ]]],
    ])]);

    // AT returns HTTP 200 with a 4xx *status code* per recipient — treating the
    // envelope as success would log a blacklisted number as SENT forever.
    expect(app(SmsGateway::class)->sendSms('+265888123456', 'Hello'))->toBeNull();
    expect(SmsLog::sole()->delivery_status)->toBe(SmsDeliveryStatus::FAILED);
});

it('still leaves an audit row when the transport throws', function () {
    config(['sms.gateway' => 'africastalking', 'africastalking.api_key' => 'test-key']);

    Http::fake(fn () => throw new RuntimeException('Connection timed out'));

    expect(app(SmsGateway::class)->sendSms('+265888123456', 'Hello'))->toBeNull();

    $log = SmsLog::sole();
    expect($log->delivery_status)->toBe(SmsDeliveryStatus::FAILED)
        ->and($log->failure_reason)->toContain('Connection timed out');
});

// ── Dialo driver ─────────────────────────────────────────────────────────

/**
 * @return array<string, mixed>
 */
function dialoMessage(array $overrides = []): array
{
    return array_merge([
        'id' => '01a23d53-e5e8-7395-afe9-738156662681',
        'destination_msisdn' => '+265991234567',
        'carrier' => 'airtel_mw',
        'segments' => 1,
        'cost_minor' => 2000,
        'currency' => 'MWK',
        'status' => 'submitted',
        'failed_reason' => null,
        'submitted_at' => '2026-12-03T19:13:58.000000Z',
        'delivered_at' => null,
        'failed_at' => null,
    ], $overrides);
}

it('sends through Dialo with the bearer key, the sender and the body', function () {
    config(['sms.gateway' => 'dialo', 'sms.dialo.api_key' => 'dialo-test-key', 'sms.dialo.sender' => 'SAPP II',
        'sms.dialo.base_url' => 'https://dialo.test']);

    Http::fake(['dialo.test/*' => Http::response(['data' => dialoMessage()], 201)]);

    $messageId = app(SmsGateway::class)->sendSms('+265991234567', 'Hello', 'VOUCHER_ISSUED');

    expect($messageId)->toBe('01a23d53-e5e8-7395-afe9-738156662681');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://dialo.test/api/sms/messages'
        && $request->hasHeader('Authorization', 'Bearer dialo-test-key')
        && $request['to'] === '+265991234567'
        && $request['body'] === 'Hello'
        && $request['sender'] === 'SAPP II');

    $log = SmsLog::sole();
    expect($log->gateway)->toBe('dialo')
        ->and($log->delivery_status)->toBe(SmsDeliveryStatus::SENT)
        ->and($log->status)->toBe('submitted')
        ->and($log->cost)->toBe('MWK 20.00')
        ->and((float) $log->cost_value)->toBe(20.0);
});

it('records the reason when Dialo refuses a message', function () {
    config(['sms.gateway' => 'dialo', 'sms.dialo.api_key' => 'dialo-test-key']);

    Http::fake(['*' => Http::response(['message' => 'The body field is required.'], 422)]);

    expect(app(SmsGateway::class)->sendSms('+265991234567', 'Hello'))->toBeNull();

    $log = SmsLog::sole();
    expect($log->delivery_status)->toBe(SmsDeliveryStatus::FAILED)
        ->and($log->status_code)->toBe(422)
        ->and($log->failure_reason)->toBe('The body field is required.');
});

it('treats a message Dialo accepts as already failed as a failure', function () {
    config(['sms.gateway' => 'dialo', 'sms.dialo.api_key' => 'dialo-test-key']);

    Http::fake(['*' => Http::response(['data' => dialoMessage(['status' => 'failed', 'failed_reason' => 'Unknown subscriber'])], 201)]);

    expect(app(SmsGateway::class)->sendSms('+265991234567', 'Hello'))->toBeNull();
    expect(SmsLog::sole()->failure_reason)->toBe('Unknown subscriber');
});

it('reads a Dialo delivery back from the message resource', function () {
    config(['sms.dialo.api_key' => 'dialo-test-key', 'sms.dialo.base_url' => 'https://dialo.test']);

    Http::fake(['dialo.test/api/sms/messages/*' => Http::response(['data' => dialoMessage([
        'status' => 'delivered', 'delivered_at' => '2026-12-03T19:13:59.000000Z',
    ])])]);

    $receipt = app(DialoSmsService::class)->fetchDeliveryStatus('01a23d53-e5e8-7395-afe9-738156662681');

    expect($receipt->status)->toBe(SmsDeliveryStatus::DELIVERED)
        ->and($receipt->recipient)->toBe('+265991234567')
        ->and($receipt->reason)->toBeNull();
});

it('applies a Dialo delivery callback to the matching log row', function () {
    $log = SmsLog::create([
        'recipient' => '+265991234567',
        'message' => 'Hello',
        'gateway' => 'dialo',
        'message_id' => 'DLO-1',
        'delivery_status' => SmsDeliveryStatus::SENT,
        'created_at' => now(),
    ]);

    postJson('/api/webhooks/sms/dialo', ['data' => dialoMessage([
        'id' => 'DLO-1', 'status' => 'failed', 'failed_reason' => 'Absent subscriber',
    ])])->assertOk();

    $log->refresh();
    expect($log->delivery_status)->toBe(SmsDeliveryStatus::FAILED)
        ->and($log->failure_reason)->toBe('Absent subscriber');
});

// ── Delivery receipts ────────────────────────────────────────────────────

it('applies an Africa\'s Talking delivery report to the matching log row', function () {
    $log = SmsLog::create([
        'recipient' => '+265888123456',
        'message' => 'Hello',
        'gateway' => 'africastalking',
        'message_id' => 'ATXid_abc123',
        'delivery_status' => SmsDeliveryStatus::SENT,
        'created_at' => now(),
    ]);

    postJson('/api/webhooks/sms/africastalking', [
        'id' => 'ATXid_abc123',
        'status' => 'Success',
        'phoneNumber' => '+265888123456',
    ])->assertOk()->assertJsonPath('status', 'OK');

    $log->refresh();
    expect($log->delivery_status)->toBe(SmsDeliveryStatus::DELIVERED)
        ->and($log->delivered_at)->not->toBeNull();
});

it('maps a MeTicket DLR onto the normalized failure status', function () {
    $log = SmsLog::create([
        'recipient' => '+265888123456',
        'message' => 'Hello',
        'gateway' => 'meticket',
        'message_id' => 'MT-1',
        'delivery_status' => SmsDeliveryStatus::SENT,
        'created_at' => now(),
    ]);

    postJson('/api/webhooks/sms/meticket', [
        'event' => 'dlr',
        'messageId' => 'MT-1',
        'stat' => 'UNDELIV',
        'err' => '012',
    ])->assertOk();

    $log->refresh();
    expect($log->delivery_status)->toBe(SmsDeliveryStatus::UNDELIVERED)
        ->and($log->failure_reason)->toBe('UNDELIV (err 012)');
});

it('does not walk a delivered message back to sent on a late receipt', function () {
    $log = SmsLog::create([
        'recipient' => '+265888123456',
        'message' => 'Hello',
        'gateway' => 'africastalking',
        'message_id' => 'ATXid_abc123',
        'delivery_status' => SmsDeliveryStatus::DELIVERED,
        'delivered_at' => now()->subHour(),
        'created_at' => now()->subHour(),
    ]);

    // Gateways retry callbacks; a re-delivered "Submitted" must not undo a
    // confirmed delivery.
    postJson('/api/webhooks/sms/africastalking', ['id' => 'ATXid_abc123', 'status' => 'Submitted'])->assertOk();

    expect($log->refresh()->delivery_status)->toBe(SmsDeliveryStatus::DELIVERED);
});

it('accepts but ignores a payload that is not a delivery report', function () {
    postJson('/api/webhooks/sms/meticket', ['event' => 'mo', 'text' => 'STOP'])
        ->assertStatus(202)
        ->assertJsonPath('reason', 'UNRECOGNISED_PAYLOAD');
});

it('rejects a receipt for an unknown gateway slug', function () {
    postJson('/api/webhooks/sms/pigeon-post', ['id' => 'x', 'status' => 'Success'])
        ->assertNotFound();
});

it('reports an unmatched receipt without creating a row', function () {
    postJson('/api/webhooks/sms/africastalking', ['id' => 'never-sent', 'status' => 'Success'])
        ->assertOk()
        ->assertJsonPath('status', 'UNMATCHED');

    expect(SmsLog::count())->toBe(0);
});

// ── Dispatcher ───────────────────────────────────────────────────────────

it('queues to the outbox rather than sending inline', function () {
    $queued = app(NotificationDispatcher::class)->send('0888123456', 'VOUCHER_ISSUED', [
        'farmer_name' => 'John',
        'voucher_code' => 'V-ABC123',
        'entitlement' => 'NPK 50kg',
    ]);

    expect($queued)->not->toBeNull();

    // Variables, not prose: a wording fix reaches messages already queued, and
    // one copy of the text is stored instead of a hundred thousand.
    $row = OutboxMessage::sole();
    expect($row->recipient)->toBe('+265888123456')
        ->and($row->template_code)->toBe('VOUCHER_ISSUED')
        ->and($row->variables['voucher_code'])->toBe('V-ABC123')
        ->and($row->state->value)->toBe('PENDING');
});

it('records an unusable number as unreachable without throwing', function () {
    // A bad phone number is a data-quality problem; it must never surface as an
    // exception inside the voucher issue that triggered the notification. It
    // must not vanish either — the row is how anyone learns the beneficiary was
    // never told.
    app(NotificationDispatcher::class)->send('12', 'VOUCHER_ISSUED');
    app(NotificationDispatcher::class)->send(null, 'VOUCHER_ISSUED');

    expect(OutboxMessage::count())->toBe(2)
        ->and(OutboxMessage::where('state', 'UNREACHABLE')->count())->toBe(2);

    // Nothing here is ever handed to a gateway.
    expect(OutboxMessage::due(8)->count())->toBe(0);
});

it('sends nothing when the master switch is off', function () {
    config(['sms.enabled' => false]);

    expect(app(NotificationDispatcher::class)->send('0888123456', 'VOUCHER_ISSUED'))->toBeNull();

    expect(OutboxMessage::count())->toBe(0);
});
