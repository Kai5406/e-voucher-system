<?php

use App\Enums\MessageChannel;
use App\Enums\OutboxMessageStatus;
use App\Jobs\DeliverOutboxMessageJob;
use App\Models\AuditEvent;
use App\Models\OutboxMessage;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionsService;
use App\Services\Sms\OutboxService;
use App\Support\PermissionsCatalog;
use App\Support\Sms\SmsTriggerCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();

    // The log driver is the local default and sends nothing. Nothing in this
    // file should ever touch a real carrier, and the live Africa's Talking key
    // is in .env, so this is stated rather than assumed.
    config(['sms.gateway' => 'log']);
});

/* ─────────────────────────── helpers ──────────────────────────────────── */

/**
 * A queued message, aged by hand.
 *
 * `created_at` is set after creation because Eloquent stamps it on insert, and
 * the age is the whole subject of these tests.
 */
function agedMessage(
    string $templateCode,
    int $hoursOld,
    string $state = 'PENDING',
    MessageChannel $channel = MessageChannel::SMS,
): OutboxMessage {
    $message = OutboxMessage::create([
        'template_code' => $templateCode,
        'channel' => $channel,
        'recipient' => '+265888123456',
        'variables' => ['farmer_name' => 'John'],
        'state' => $state,
        'attempts' => 0,
    ]);

    $message->forceFill(['created_at' => now()->subHours($hoursOld)])->save();

    return $message->refresh();
}

function outbox(): OutboxService
{
    return app(OutboxService::class);
}

function staleUser(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/* ─────────────────────── each trigger's own window ────────────────────── */

it('gives every trigger a freshness window', function () {
    $catalog = app(SmsTriggerCatalog::class);

    foreach ($catalog->codes() as $code) {
        // A trigger with no window would be the one that sends a year late.
        expect($catalog->staleAfterHours($code))->toBeGreaterThan(0);
    }
});

it('keeps a sign-in code fresh for an hour, not a week', function () {
    $catalog = app(SmsTriggerCatalog::class);

    // The code itself expires in minutes. One arriving tomorrow cannot be used
    // and reads as somebody else trying to get into the account.
    expect($catalog->staleAfterHours('LOGIN_CODE'))->toBe(1);
    expect($catalog->staleAfterHours('VOUCHER_ISSUED'))->toBeGreaterThan(24);
});

it('falls back to the config window for a trigger it does not know', function () {
    config(['outbox.stale_after_hours' => 99]);

    // A trigger renamed in code while rows for the old name are still queued.
    // The fallback must be a window, never immunity.
    expect(app(SmsTriggerCatalog::class)->staleAfterHours('GONE_AWAY'))->toBe(99);
});

/* ─────────────────────────── what is due ──────────────────────────────── */

it('does not call an old message due, however long it has waited', function () {
    agedMessage('VOUCHER_ISSUED', 24);
    agedMessage('VOUCHER_ISSUED', 24 * 60);

    $due = OutboxMessage::query()->due(8)->get();

    expect($due)->toHaveCount(1);
    expect($due->first()->created_at->isAfter(now()->subDays(2)))->toBeTrue();
});

it('judges each message against its own trigger, not one global number', function () {
    $staleCode = agedMessage('LOGIN_CODE', 5);        // window 1h  → stale
    $freshVoucher = agedMessage('VOUCHER_ISSUED', 5); // window 168h → fresh

    $dueIds = OutboxMessage::query()->due(8)->pluck('id');

    expect($dueIds)->toContain($freshVoucher->getKey());
    expect($dueIds)->not->toContain($staleCode->getKey());
});

it('counts a stale message as stale whichever retryable state it is in', function () {
    agedMessage('VOUCHER_REDEEMED', 24 * 30, 'PENDING');
    agedMessage('VOUCHER_REDEEMED', 24 * 30, 'FAILED');

    expect(OutboxMessage::query()->staleQueued()->count())->toBe(2);
});

it('does not touch a message that has already resolved', function () {
    // Time does not make a sent message stale. The only rows in scope are the
    // ones still waiting to go out.
    agedMessage('VOUCHER_ISSUED', 24 * 90, 'SENT');
    agedMessage('VOUCHER_ISSUED', 24 * 90, 'CANCELLED');
    agedMessage('VOUCHER_ISSUED', 24 * 90, 'UNREACHABLE');

    expect(OutboxMessage::query()->staleQueued()->count())->toBe(0);
});

/* ─────────────────────────── the sweep ────────────────────────────────── */

it('retires an old message instead of sending it', function () {
    $old = agedMessage('VOUCHER_ISSUED', 24 * 65);

    $retired = outbox()->sweepStale();

    expect($retired)->toBe(1);
    expect($old->refresh()->state)->toBe(OutboxMessageStatus::STALE);
});

it('writes the age and the window onto the row, so the decision is readable', function () {
    $old = agedMessage('VOUCHER_REDEEMED', 100);

    outbox()->sweepStale();

    $error = (string) $old->refresh()->error;
    expect($error)->toContain('100 hours ago');
    expect($error)->toContain('72 hour window');
    expect($error)->toContain('VOUCHER_REDEEMED');
});

it('leaves a fresh message alone', function () {
    $fresh = agedMessage('VOUCHER_ISSUED', 2);

    expect(outbox()->sweepStale())->toBe(0);
    expect($fresh->refresh()->state)->toBe(OutboxMessageStatus::PENDING);
});

it('keeps the row rather than deleting it', function () {
    agedMessage('VOUCHER_ISSUED', 24 * 65);

    outbox()->sweepStale();

    // "4,000 stale" is the fact that tells an operator the gateway was off.
    // A delete would leave them with a quiet, tidy, uninformative outbox.
    expect(OutboxMessage::query()->count())->toBe(1);
});

it('audits the sweep once per run, not once per message', function () {
    foreach (range(1, 5) as $i) {
        agedMessage('VOUCHER_ISSUED', 24 * 65);
    }
    agedMessage('LOGIN_CODE', 48);

    outbox()->sweepStale();

    $events = AuditEvent::query()->where('action', 'notification.stale_swept')->get();

    expect($events)->toHaveCount(1);
    expect($events->first()->meta['retired'])->toBe(6);
    expect($events->first()->meta['by_trigger']['VOUCHER_ISSUED'])->toBe(5);
    expect($events->first()->meta['by_trigger']['LOGIN_CODE'])->toBe(1);
});

it('records which gateway was active when it swept', function () {
    agedMessage('VOUCHER_ISSUED', 24 * 65);

    outbox()->sweepStale();

    // The question afterwards is always "was this on the day we went live?".
    $event = AuditEvent::query()->where('action', 'notification.stale_swept')->firstOrFail();
    expect($event->meta['gateway'])->toBe('log');
    expect($event->meta['oldest_hours'])->toBeGreaterThan(24);
});

it('says nothing and does nothing when there is no backlog', function () {
    expect(outbox()->sweepStale())->toBe(0);
    expect(AuditEvent::query()->where('action', 'notification.stale_swept')->count())->toBe(0);
});

/* ─────────────────────── the processor's behaviour ────────────────────── */

it('sweeps before it sends, so a switch cannot fire the backlog', function () {
    $old = agedMessage('VOUCHER_ISSUED', 24 * 65);

    artisan('outbox:process')
        ->expectsOutputToContain('Retired 1 message(s) too old to send')
        ->assertExitCode(0);

    expect($old->refresh()->state)->toBe(OutboxMessageStatus::STALE);
});

it('changes nothing on a dry run, but says what it would retire', function () {
    $old = agedMessage('VOUCHER_ISSUED', 24 * 65);

    artisan('outbox:process --dry-run')
        ->expectsOutputToContain('1 message(s) would be retired')
        ->assertExitCode(0);

    // A dry run that quietly retired rows would be a dry run nobody can trust.
    expect($old->refresh()->state)->toBe(OutboxMessageStatus::PENDING);
});

/* ─────────────────────── not retryable by hand ────────────────────────── */

it('does not offer a hand retry on a stale message', function () {
    // A retry resets the attempt counter and re-queues, and the next run would
    // simply sweep it again. Offering the button would be a lie.
    expect(OutboxMessageStatus::STALE->isManuallyRetryable())->toBeFalse();
    expect(OutboxMessageStatus::STALE->isRetryable())->toBeFalse();
});

it('refuses a retry request for a stale message', function () {
    $old = agedMessage('VOUCHER_ISSUED', 24 * 65);
    outbox()->sweepStale();

    actingAs(staleUser('admin'))
        ->postJson("/api/v1/outbox/{$old->getKey()}/retry")
        ->assertStatus(422);
});

it('does not count a stale message as needing a human', function () {
    // It is a correct decision, not a fault. Mixing it into the problem count
    // would send somebody hunting for a break that is not there.
    expect(OutboxMessageStatus::STALE->needsAttention())->toBeFalse();
    expect(OutboxMessageStatus::needingAttention())->not->toContain('STALE');
});

it('reports the stale count separately in the outbox stats', function () {
    agedMessage('VOUCHER_ISSUED', 24 * 65);
    outbox()->sweepStale();

    actingAs(staleUser('admin'))
        ->getJson('/api/v1/outbox/stats')
        ->assertOk()
        ->assertJsonPath('data.stale', 1)
        ->assertJsonPath('data.needs_attention', 0);
});

/* ─────────────────────────── the preflight ────────────────────────────── */

it('reports a backlog as retirable rather than as about to be sent', function () {
    agedMessage('VOUCHER_ISSUED', 24 * 65);
    agedMessage('VOUCHER_ISSUED', 24 * 65);

    artisan('sms:preflight')
        ->expectsOutputToContain('Would be retired as too old')
        ->assertExitCode(0);
});

it('blocks the switch when fresh messages would go out immediately', function () {
    agedMessage('VOUCHER_ISSUED', 1);

    // The dangerous moment is not a bug: it is one line of .env on a machine
    // with a queue, and the scheduler running a minute later.
    artisan('sms:preflight --gateway=africastalking')
        ->expectsOutputToContain('would go out on the next scheduler tick')
        ->assertExitCode(1);
});

it('passes when there is nothing waiting to fire', function () {
    artisan('sms:preflight --gateway=africastalking')->assertExitCode(0);
});

it('sends nothing and changes nothing', function () {
    $fresh = agedMessage('VOUCHER_ISSUED', 1);
    $old = agedMessage('VOUCHER_ISSUED', 24 * 65);

    artisan('sms:preflight');

    expect($fresh->refresh()->state)->toBe(OutboxMessageStatus::PENDING);
    expect($old->refresh()->state)->toBe(OutboxMessageStatus::PENDING);
    expect(OutboxMessage::query()->where('state', OutboxMessageStatus::SENT)->count())->toBe(0);
});

it('warns while the log driver is active, so a pass is not mistaken for live', function () {
    artisan('sms:preflight')
        ->expectsOutputToContain('log driver is active')
        ->assertExitCode(0);
});

/* ───────────── the accelerator job, which bypasses due() ──────────────── */

it('declines a stale message in the immediate job too', function () {
    // This job is handed an id and does not go through `due()`. It bites when
    // the queue worker has been down: the jobs pile up, and the moment a
    // worker starts it runs every one of them.
    $old = agedMessage('LOGIN_CODE', 26);

    (new DeliverOutboxMessageJob($old->getKey()))->handle(outbox());

    // Untouched, not claimed: the sweep is what records the decision.
    expect($old->refresh()->state)->toBe(OutboxMessageStatus::PENDING);
    expect($old->refresh()->attempts)->toBe(0);
});

it('still delivers a fresh message through the immediate job', function () {
    $fresh = agedMessage('LOGIN_CODE', 0);

    (new DeliverOutboxMessageJob($fresh->getKey()))->handle(outbox());

    // The log driver accepts everything, so a fresh one must come out SENT -
    // otherwise the guard above is just breaking sign-in codes.
    expect($fresh->refresh()->state)->toBe(OutboxMessageStatus::SENT);
});

it('agrees with the sweep about what is stale', function () {
    // One method per path would drift. `hasGoneStale()` and `staleQueued()`
    // must answer the same question the same way.
    $old = agedMessage('VOUCHER_REDEEMED', 80);
    $fresh = agedMessage('VOUCHER_REDEEMED', 10);

    expect($old->hasGoneStale())->toBeTrue();
    expect($fresh->hasGoneStale())->toBeFalse();

    $swept = OutboxMessage::query()->staleQueued()->pluck('id');
    expect($swept)->toContain($old->getKey());
    expect($swept)->not->toContain($fresh->getKey());
});
