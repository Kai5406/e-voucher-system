<?php

use App\Enums\SmsDeliveryStatus;
use App\Models\OutboxMessage;
use App\Models\Role;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function smsActor(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function makeSmsLog(array $overrides = []): SmsLog
{
    return SmsLog::create(array_merge([
        'recipient' => '+265888123456',
        'message' => 'Voucher V-ABC123 issued.',
        'template_code' => 'VOUCHER_ISSUED',
        'gateway' => 'africastalking',
        'message_id' => 'ATXid_'.uniqid(),
        'status' => 'Success',
        'delivery_status' => SmsDeliveryStatus::DELIVERED,
        'created_at' => now(),
    ], $overrides));
}

it('lists the SMS log for a permitted user', function () {
    makeSmsLog();
    makeSmsLog(['recipient' => '+265991000111', 'delivery_status' => SmsDeliveryStatus::FAILED]);

    actingAs(smsActor(), 'sanctum')
        ->getJson('/api/v1/sms-logs')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('filters the SMS log by delivery status', function () {
    makeSmsLog();
    makeSmsLog(['delivery_status' => SmsDeliveryStatus::FAILED, 'failure_reason' => 'UserInBlacklist']);

    actingAs(smsActor(), 'sanctum')
        ->getJson('/api/v1/sms-logs?delivery_status=FAILED')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.failure_reason', 'UserInBlacklist');
});

it('reports a delivery rate in the stats endpoint', function () {
    makeSmsLog();
    makeSmsLog();
    makeSmsLog(['delivery_status' => SmsDeliveryStatus::FAILED]);
    makeSmsLog(['delivery_status' => SmsDeliveryStatus::UNDELIVERED]);

    actingAs(smsActor(), 'sanctum')
        ->getJson('/api/v1/sms-logs/stats')
        ->assertOk()
        ->assertJsonPath('data.total', 4)
        ->assertJsonPath('data.by_status.DELIVERED', 2)
        ->assertJsonPath('data.by_status.FAILED', 1)
        ->assertJsonPath('data.delivery_rate', 50);
});

it('re-queues a failed message through the outbox', function () {
    $log = makeSmsLog(['delivery_status' => SmsDeliveryStatus::FAILED, 'failure_reason' => 'Handset off']);
    $original = OutboxMessage::create([
        'template_code' => 'VOUCHER_ISSUED',
        'recipient' => $log->recipient,
        'variables' => ['farmer_name' => 'John', 'voucher_code' => 'V-ABC123'],
        'provider_message_id' => $log->message_id,
        'state' => 'SENT',
        'sent_at' => now(),
    ]);

    actingAs(smsActor(), 'sanctum')
        ->postJson("/api/v1/sms-logs/{$log->id}/resend")
        ->assertStatus(202);

    // A fresh copy, not a mutation of the original: the first attempt genuinely
    // happened and its record must stay intact.
    $copy = OutboxMessage::whereKeyNot($original->id)->sole();
    expect($copy->recipient)->toBe($log->recipient)
        ->and($copy->variables['voucher_code'])->toBe('V-ABC123')
        ->and($copy->state->value)->toBe('PENDING');
});

it('cannot resend a message that has no outbox record', function () {
    $log = makeSmsLog(['delivery_status' => SmsDeliveryStatus::FAILED]);

    // Sent outside the normal path (sms:test, or predating the outbox) — there
    // are no variables to re-render from.
    actingAs(smsActor(), 'sanctum')
        ->postJson("/api/v1/sms-logs/{$log->id}/resend")
        ->assertStatus(422);
});

it('refuses to resend a message that was already delivered', function () {
    Queue::fake();
    $log = makeSmsLog();

    // Re-sending a delivered alert tells a beneficiary their voucher was
    // redeemed twice — the exact false alarm this channel exists to prevent.
    actingAs(smsActor(), 'sanctum')
        ->postJson("/api/v1/sms-logs/{$log->id}/resend")
        ->assertStatus(422);

    expect(OutboxMessage::count())->toBe(0);
});

it('denies the SMS log to a role without the permission', function () {
    makeSmsLog();

    actingAs(smsActor('dealer'), 'sanctum')
        ->getJson('/api/v1/sms-logs')
        ->assertForbidden();
});

it('denies resend to a role that may only view', function () {
    $log = makeSmsLog(['delivery_status' => SmsDeliveryStatus::FAILED]);

    // M&E can read the log and export it, but must not be able to re-trigger
    // messages to beneficiaries.
    actingAs(smsActor('mne'), 'sanctum')
        ->postJson("/api/v1/sms-logs/{$log->id}/resend")
        ->assertForbidden();
});

it('exports the SMS log as CSV', function () {
    makeSmsLog();

    $response = actingAs(smsActor(), 'sanctum')->get('/api/v1/sms-logs/export');

    $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    expect($response->streamedContent())->toContain('+265888123456')->toContain('VOUCHER_ISSUED');
});
