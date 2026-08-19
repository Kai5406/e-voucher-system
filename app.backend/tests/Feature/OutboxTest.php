<?php

use App\Enums\OutboxMessageStatus;
use App\Models\OutboxMessage;
use App\Models\Role;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\PermissionsService;
use App\Services\Sms\MessageTemplateService;
use App\Services\Sms\OutboxService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    app(MessageTemplateService::class)->sync();

    config(['sms.gateway' => 'africastalking', 'africastalking.api_key' => 'test-key', 'africastalking.username' => 'sandbox']);
});

function outboxActor(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function queueMessage(array $overrides = []): OutboxMessage
{
    return OutboxMessage::create(array_merge([
        'template_code' => 'VOUCHER_ISSUED',
        'recipient' => '+265888123456',
        'variables' => [
            'farmer_name' => 'John',
            'voucher_code' => 'V-ABC123',
            'entitlement' => 'NPK 50kg',
        ],
        'state' => OutboxMessageStatus::PENDING,
        'attempts' => 0,
    ], $overrides));
}

function fakeGatewayAccepts(): void
{
    Http::fake(['*' => Http::response([
        'SMSMessageData' => ['Recipients' => [[
            'statusCode' => 101, 'status' => 'Success',
            'cost' => 'MWK 20.0000', 'messageId' => 'ATXid_'.uniqid(),
        ]]],
    ])]);
}

// ── Processing ───────────────────────────────────────────────────────────

it('renders from the current template and marks the message sent', function () {
    fakeGatewayAccepts();
    $message = queueMessage();

    artisan('outbox:process')->assertSuccessful();

    $message->refresh();
    expect($message->state)->toBe(OutboxMessageStatus::SENT)
        ->and($message->provider_message_id)->not->toBeNull()
        ->and($message->sent_at)->not->toBeNull()
        ->and($message->attempts)->toBe(1);

    // Variables are stored, not prose, so this is where the wording is applied.
    expect(SmsLog::sole()->message)->toContain('John')->toContain('V-ABC123');
});

it('picks up a wording change made after the message was queued', function () {
    fakeGatewayAccepts();
    queueMessage();

    app(MessageTemplateService::class)->updateBody(
        app(MessageTemplateService::class)->resolve('VOUCHER_ISSUED'),
        'REWRITTEN: {farmer_name} / {voucher_code}',
    );

    artisan('outbox:process')->assertSuccessful();

    // The point of storing variables rather than rendered text: a correction
    // reaches everything still queued.
    expect(SmsLog::sole()->message)->toBe('REWRITTEN: John / V-ABC123');
});

it('backs off and retries when the gateway refuses', function () {
    Http::fake(['*' => Http::response(['SMSMessageData' => ['Message' => 'InsufficientBalance', 'Recipients' => []]])]);
    $message = queueMessage();

    artisan('outbox:process')->assertSuccessful();

    $message->refresh();
    expect($message->state)->toBe(OutboxMessageStatus::FAILED)
        ->and($message->attempts)->toBe(1)
        ->and($message->error)->not->toBeNull()
        ->and($message->next_attempt_at)->not->toBeNull();
});

it('does not pick up a message that is still inside its backoff window', function () {
    fakeGatewayAccepts();
    $message = queueMessage([
        'state' => OutboxMessageStatus::FAILED,
        'attempts' => 1,
        'next_attempt_at' => now()->addMinutes(10),
    ]);

    artisan('outbox:process')->assertSuccessful();

    expect($message->fresh()->state)->toBe(OutboxMessageStatus::FAILED)
        ->and($message->fresh()->attempts)->toBe(1);
});

it('gives up once the attempt ceiling is reached', function () {
    Http::fake(['*' => Http::response(['SMSMessageData' => ['Message' => 'Rejected', 'Recipients' => []]])]);
    $message = queueMessage(['state' => OutboxMessageStatus::FAILED, 'attempts' => 7]);

    artisan('outbox:process --max-attempts=8')->assertSuccessful();

    expect($message->fresh()->state)->toBe(OutboxMessageStatus::EXHAUSTED)
        ->and($message->fresh()->next_attempt_at)->toBeNull();
});

it('abandons a message whose trigger has been switched off', function () {
    fakeGatewayAccepts();
    app(MessageTemplateService::class)->resolve('VOUCHER_ISSUED')->update(['is_active' => false]);
    $message = queueMessage();

    artisan('outbox:process')->assertSuccessful();

    // Retrying will not conjure a template — burning eight attempts on it is
    // pure waste.
    expect($message->fresh()->state)->toBe(OutboxMessageStatus::EXHAUSTED);
    expect(SmsLog::count())->toBe(0);
});

it('leaves messages queued when the gateway is not configured', function () {
    config(['africastalking.api_key' => '']);
    $message = queueMessage();

    artisan('outbox:process')->assertSuccessful();

    // Burning attempts against a gateway that cannot possibly accept them
    // would exhaust the queue during an outage.
    expect($message->fresh()->state)->toBe(OutboxMessageStatus::PENDING)
        ->and($message->fresh()->attempts)->toBe(0);
});

it('leaves messages queued while the processor is paused', function () {
    fakeGatewayAccepts();
    config(['outbox.enabled' => false]);
    $message = queueMessage();

    artisan('outbox:process')->assertSuccessful();

    expect($message->fresh()->state)->toBe(OutboxMessageStatus::PENDING);
});

it('reports a dry run without sending or consuming attempts', function () {
    fakeGatewayAccepts();
    $message = queueMessage();

    artisan('outbox:process --dry-run')->assertSuccessful();

    expect($message->fresh()->state)->toBe(OutboxMessageStatus::PENDING)
        ->and($message->fresh()->attempts)->toBe(0);
    expect(SmsLog::count())->toBe(0);
});

// ── Concurrency ──────────────────────────────────────────────────────────

it('lets only one worker claim a message', function () {
    $message = queueMessage();
    $outbox = app(OutboxService::class);

    expect($outbox->claim($message))->toBeTrue();

    // The scheduled processor and the immediate job routinely race on an OTP.
    // Losing the race must mean "skip", not "send it again".
    expect($outbox->claim($message->fresh()))->toBeFalse();
});

it('releases a message whose worker died mid-send', function () {
    fakeGatewayAccepts();
    $message = queueMessage([
        'state' => OutboxMessageStatus::SENDING,
        'attempts' => 1,
    ]);
    // Reach past the model so updated_at is genuinely stale.
    OutboxMessage::whereKey($message->id)->update(['updated_at' => now()->subHour()]);

    artisan('outbox:process')->assertSuccessful();

    // Without this, a crashed process parks messages in SENDING forever:
    // invisible to the due scope, never retried, never delivered.
    expect($message->fresh()->state)->toBe(OutboxMessageStatus::SENT);
});

it('does not reclaim a message that is still legitimately in flight', function () {
    fakeGatewayAccepts();
    $message = queueMessage(['state' => OutboxMessageStatus::SENDING, 'attempts' => 1]);

    artisan('outbox:process')->assertSuccessful();

    expect($message->fresh()->state)->toBe(OutboxMessageStatus::SENDING);
});

// ── Operator controls ────────────────────────────────────────────────────

it('lists the outbox and filters to what needs attention', function () {
    queueMessage();
    queueMessage(['state' => OutboxMessageStatus::FAILED, 'error' => 'Gateway timeout']);
    queueMessage(['state' => OutboxMessageStatus::EXHAUSTED]);
    queueMessage(['state' => OutboxMessageStatus::SENT]);

    actingAs(outboxActor(), 'sanctum')
        ->getJson('/api/v1/outbox?problems=1')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('reports outbox counts by state', function () {
    queueMessage();
    queueMessage(['state' => OutboxMessageStatus::FAILED]);
    queueMessage(['state' => OutboxMessageStatus::EXHAUSTED]);

    actingAs(outboxActor(), 'sanctum')
        ->getJson('/api/v1/outbox/stats')
        ->assertOk()
        ->assertJsonPath('data.total', 3)
        ->assertJsonPath('data.needs_attention', 2)
        ->assertJsonPath('data.unreachable', 0)
        ->assertJsonPath('data.queued', 1);
});

it('counts unreachable beneficiaries separately from delivery failures', function () {
    queueMessage(['state' => OutboxMessageStatus::FAILED]);
    queueMessage(['state' => OutboxMessageStatus::UNREACHABLE, 'recipient' => '123']);
    queueMessage(['state' => OutboxMessageStatus::UNREACHABLE, 'recipient' => '(none on record)']);

    // Both need a human, but they are different jobs: one is retried here, the
    // other is fixed on the beneficiary's record. The UI needs to tell them
    // apart to avoid offering a retry that cannot work.
    actingAs(outboxActor(), 'sanctum')
        ->getJson('/api/v1/outbox/stats')
        ->assertOk()
        ->assertJsonPath('data.needs_attention', 3)
        ->assertJsonPath('data.unreachable', 2);
});

it('includes unreachable messages in what needs attention', function () {
    queueMessage();
    queueMessage(['state' => OutboxMessageStatus::UNREACHABLE, 'recipient' => '123']);

    actingAs(outboxActor(), 'sanctum')
        ->getJson('/api/v1/outbox?problems=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.state', 'UNREACHABLE');
});

it('refuses to retry an unreachable message, because the address is the problem', function () {
    $message = queueMessage(['state' => OutboxMessageStatus::UNREACHABLE, 'recipient' => '123']);

    actingAs(outboxActor(), 'sanctum')
        ->postJson("/api/v1/outbox/{$message->id}/retry")
        ->assertStatus(422);

    expect($message->fresh()->state)->toBe(OutboxMessageStatus::UNREACHABLE);
});

it('leaves unreachable messages out of the bulk retry', function () {
    queueMessage(['state' => OutboxMessageStatus::FAILED]);
    $unreachable = queueMessage(['state' => OutboxMessageStatus::UNREACHABLE, 'recipient' => '123']);

    actingAs(outboxActor(), 'sanctum')
        ->postJson('/api/v1/outbox/retry-failed')
        ->assertOk()
        ->assertJsonPath('data.requeued', 1);

    // Sweeping it into PENDING would send it to the same unusable number and
    // fail again, burning attempts and hiding the real fix.
    expect($unreachable->fresh()->state)->toBe(OutboxMessageStatus::UNREACHABLE);
});

it('shows a queued message rendered as the recipient would receive it', function () {
    $message = queueMessage();

    actingAs(outboxActor(), 'sanctum')
        ->getJson("/api/v1/outbox/{$message->id}")
        ->assertOk()
        ->assertJsonPath('data.rendered_body', fn (string $body) => str_contains($body, 'V-ABC123'));
});

it('re-queues a failed message with a fresh attempt budget', function () {
    $message = queueMessage([
        'state' => OutboxMessageStatus::EXHAUSTED,
        'attempts' => 8,
        'error' => 'Insufficient balance',
    ]);

    actingAs(outboxActor(), 'sanctum')
        ->postJson("/api/v1/outbox/{$message->id}/retry")
        ->assertOk();

    // An operator retrying after fixing the cause wants a full budget, not the
    // zero attempts left over from the original failure.
    $message->refresh();
    expect($message->state)->toBe(OutboxMessageStatus::PENDING)
        ->and($message->attempts)->toBe(0)
        ->and($message->error)->toBeNull();
});

it('refuses to retry a message that has not failed', function () {
    $message = queueMessage();

    actingAs(outboxActor(), 'sanctum')
        ->postJson("/api/v1/outbox/{$message->id}/retry")
        ->assertStatus(422);
});

it('queues a fresh copy when re-sending an already-sent message', function () {
    $message = queueMessage(['state' => OutboxMessageStatus::SENT, 'sent_at' => now(), 'attempts' => 1]);

    actingAs(outboxActor(), 'sanctum')
        ->postJson("/api/v1/outbox/{$message->id}/resend")
        ->assertStatus(201);

    // The original attempt genuinely happened; its record must stay intact.
    expect(OutboxMessage::count())->toBe(2)
        ->and($message->fresh()->state)->toBe(OutboxMessageStatus::SENT);
});

it('cancels a queued message and then refuses to send it', function () {
    fakeGatewayAccepts();
    $message = queueMessage();

    actingAs(outboxActor(), 'sanctum')
        ->postJson("/api/v1/outbox/{$message->id}/cancel", ['reason' => 'Sent in error'])
        ->assertOk();

    artisan('outbox:process')->assertSuccessful();

    expect($message->fresh()->state)->toBe(OutboxMessageStatus::CANCELLED);
    expect(SmsLog::count())->toBe(0);
});

it('will not cancel a message that has already gone out', function () {
    $message = queueMessage(['state' => OutboxMessageStatus::SENT, 'sent_at' => now()]);

    actingAs(outboxActor(), 'sanctum')
        ->postJson("/api/v1/outbox/{$message->id}/cancel")
        ->assertStatus(422);
});

it('re-queues every stuck message in one action', function () {
    queueMessage(['state' => OutboxMessageStatus::FAILED, 'attempts' => 3]);
    queueMessage(['state' => OutboxMessageStatus::EXHAUSTED, 'attempts' => 8]);
    queueMessage(['state' => OutboxMessageStatus::SENT]);

    // After a gateway outage, clicking retry three hundred times is not a plan.
    actingAs(outboxActor(), 'sanctum')
        ->postJson('/api/v1/outbox/retry-failed')
        ->assertOk()
        ->assertJsonPath('data.requeued', 2);

    expect(OutboxMessage::where('state', OutboxMessageStatus::PENDING->value)->count())->toBe(2);
});

// ── Permissions ──────────────────────────────────────────────────────────

it('lets a viewer read the outbox but not retry from it', function () {
    $message = queueMessage(['state' => OutboxMessageStatus::FAILED]);

    actingAs(outboxActor('mne'), 'sanctum')->getJson('/api/v1/outbox')->assertOk();

    actingAs(outboxActor('mne'), 'sanctum')
        ->postJson("/api/v1/outbox/{$message->id}/retry")
        ->assertForbidden();
});

it('denies the outbox to a role without notifications access', function () {
    actingAs(outboxActor('dealer'), 'sanctum')->getJson('/api/v1/outbox')->assertForbidden();
});

it('exports the outbox as CSV', function () {
    queueMessage(['state' => OutboxMessageStatus::FAILED, 'error' => 'Gateway timeout']);

    $response = actingAs(outboxActor(), 'sanctum')->get('/api/v1/outbox/export');

    $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    expect($response->streamedContent())->toContain('Gateway timeout')->toContain('VOUCHER_ISSUED');
});
