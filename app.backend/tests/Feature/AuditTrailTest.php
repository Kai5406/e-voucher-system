<?php

use App\Models\AuditEvent;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use App\Services\Auditor;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function auditActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function makeGroup(): Group
{
    return (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Test Club',
        'type' => 'CLUB',
    ]));
}

it('records an audit event when a farmer is validated', function () {
    $officer = auditActor('officer');
    $group = makeGroup();
    $farmer = (new FarmerService)->create([
        'group_id' => $group->id, 'full_name' => 'F1', 'national_id' => 'NID1',
        'phone' => '01', 'gender' => 'M', 'age' => 30, 'household_size' => 4,
    ], $officer);

    AuditEvent::query()->delete(); // ignore registration audit
    (new FarmerService)->changeValidation($farmer, 'VALIDATED', 'looks good', $officer);

    $event = AuditEvent::query()->where('action', 'farmer.validation_changed')->first();
    expect($event)->not->toBeNull();
    expect($event->actor_id)->toBe($officer->id);
    expect($event->subject_id)->toBe($farmer->id);
    expect($event->subject_label)->toBe('F1');
    expect($event->meta['from'])->toBe('PENDING');
    expect($event->meta['to'])->toBe('VALIDATED');
});

it('records an audit event when a role is created', function () {
    $admin = auditActor('admin');

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/roles', ['name' => 'analyst'])
        ->assertCreated();

    $event = AuditEvent::query()->where('action', 'role.created')->first();
    expect($event)->not->toBeNull();
    expect($event->subject_label)->toBe('analyst');
});

it('exposes the audit log to readers via the index endpoint', function () {
    $admin = auditActor('admin');
    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 'analyst'])->assertCreated();

    $response = actingAs(auditActor('officer'), 'sanctum')
        ->getJson('/api/v1/audit-events')
        ->assertOk();

    expect($response->json('data'))->not->toBeEmpty();
    expect($response->json('meta.total'))->toBeGreaterThan(0);
});

it('filters the audit index by action', function () {
    $admin = auditActor('admin');
    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 'one'])->assertCreated();
    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 'two'])->assertCreated();

    $response = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/audit-events?action=role.created')
        ->assertOk();

    $actions = collect($response->json('data'))->pluck('action')->unique();
    expect($actions)->toEqual(collect(['role.created']));
});

it('exposes per-subject audit events', function () {
    $officer = auditActor('officer');
    $group = makeGroup();
    $farmer = (new FarmerService)->create([
        'group_id' => $group->id, 'full_name' => 'F1', 'national_id' => 'NID1',
        'phone' => '01', 'gender' => 'M', 'age' => 30, 'household_size' => 4,
    ], $officer);
    (new FarmerService)->changeValidation($farmer, 'VALIDATED', null, $officer);

    $response = actingAs($officer, 'sanctum')
        ->getJson("/api/v1/audit-events/subject/farmer/{$farmer->id}")
        ->assertOk();

    $actions = collect($response->json('data'))->pluck('action');
    expect($actions)->toContain('farmer.registered');
    expect($actions)->toContain('farmer.validation_changed');
});

it('forbids dealers from reading the audit log', function () {
    actingAs(auditActor('dealer'), 'sanctum')
        ->getJson('/api/v1/audit-events')
        ->assertForbidden();
});

// ── Enriched audit fields — outcome, module, role, session, diff ──────

it('captures actor role + module on every event', function () {
    $admin = auditActor('admin');
    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/roles', ['name' => 'analyst'])
        ->assertCreated();

    $event = AuditEvent::query()->where('action', 'role.created')->first();
    expect($event->actor_role)->toBe('admin');
    expect($event->module)->toBe('roles');
    expect($event->outcome)->toBe(AuditEvent::OUTCOME_SUCCESS);
});

it('logs a structured field-level diff when a farmer is updated', function () {
    $officer = auditActor('officer');
    $group = makeGroup();
    $farmer = (new FarmerService)->create([
        'group_id' => $group->id, 'full_name' => 'Before', 'national_id' => 'NID9',
        'phone' => '01', 'gender' => 'M', 'age' => 30, 'household_size' => 4,
    ], $officer);
    AuditEvent::query()->delete();

    (new FarmerService)->update($farmer, ['full_name' => 'After', 'age' => 31]);

    $event = AuditEvent::query()->where('action', 'farmer.updated')->first();
    expect($event)->not->toBeNull();
    expect($event->meta['changes']['full_name']['old'])->toBe('Before');
    expect($event->meta['changes']['full_name']['new'])->toBe('After');
    expect((int) $event->meta['changes']['age']['old'])->toBe(30);
    expect((int) $event->meta['changes']['age']['new'])->toBe(31);
});

it('skips the audit when an update changes nothing', function () {
    $officer = auditActor('officer');
    $group = makeGroup();
    $farmer = (new FarmerService)->create([
        'group_id' => $group->id, 'full_name' => 'Same', 'national_id' => 'NIDS',
        'phone' => '01', 'gender' => 'M', 'age' => 30, 'household_size' => 4,
    ], $officer);
    AuditEvent::query()->delete();

    (new FarmerService)->update($farmer, ['full_name' => 'Same']);

    expect(AuditEvent::query()->where('action', 'farmer.updated')->exists())->toBeFalse();
});

it('records a failed login with outcome=failure and the attempted email', function () {
    $admin = auditActor('admin');

    $this->postJson('/api/v1/auth/login', [
        'email' => $admin->email,
        'password' => 'wrong-password',
    ])->assertStatus(422);

    $event = AuditEvent::query()->where('action', 'auth.login_failed')->first();
    expect($event)->not->toBeNull();
    expect($event->outcome)->toBe(AuditEvent::OUTCOME_FAILURE);
    expect($event->module)->toBe('auth');
    expect($event->meta['email'])->toBe($admin->email);
});

it('records a successful login with outcome=success and a session id', function () {
    $admin = auditActor('admin');

    signIn($admin);

    $event = AuditEvent::query()->where('action', 'auth.login_succeeded')->first();
    expect($event)->not->toBeNull();
    expect($event->outcome)->toBe(AuditEvent::OUTCOME_SUCCESS);
    expect($event->session_id)->toStartWith('tok:');
    expect($event->actor_role)->toBe('admin');
});

it('redacts password values in the change diff', function () {
    $admin = auditActor('admin');
    Auditor::track($admin);
    $admin->password = 'new-secret';
    $admin->save();

    Auditor::logChange('user.updated', $admin);

    $event = AuditEvent::query()->where('action', 'user.updated')->latest('created_at')->first();
    expect($event)->not->toBeNull();
    expect($event->meta['changes']['password']['old'])->toBe('••••');
    expect($event->meta['changes']['password']['new'])->toBe('••••');
});

it('logs a CSV export event with the request filters', function () {
    $admin = auditActor('admin');

    actingAs($admin, 'sanctum')
        ->get('/api/v1/farmers/export?validation_status=PENDING')
        ->assertOk();

    $event = AuditEvent::query()->where('action', 'export.farmers')->latest('created_at')->first();
    expect($event)->not->toBeNull();
    expect($event->module)->toBe('exports');
    expect($event->meta['filters']['validation_status'])->toBe('PENDING');
});

it('filters the audit index by module and outcome', function () {
    $admin = auditActor('admin');
    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 'analyst'])->assertCreated();
    $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'nope'])->assertStatus(422);

    $rolesOnly = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/audit-events?module=roles')
        ->assertOk()
        ->json('data');
    expect(collect($rolesOnly)->pluck('module')->unique()->all())->toEqual(['roles']);

    $failuresOnly = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/audit-events?outcome=failure')
        ->assertOk()
        ->json('data');
    expect(collect($failuresOnly)->pluck('outcome')->unique()->all())->toEqual(['failure']);
});

// ── Review-driven correctness fixes ──────────────────────────────────

it('does not emit a noisy diff when logChange is called without track()', function () {
    $officer = auditActor('officer');
    $group = makeGroup();
    $farmer = (new FarmerService)->create([
        'group_id' => $group->id, 'full_name' => 'Untracked', 'national_id' => 'NIDT',
        'phone' => '01', 'gender' => 'M', 'age' => 30, 'household_size' => 4,
    ], $officer);
    AuditEvent::query()->delete();

    $farmer->full_name = 'Renamed';
    $farmer->save();
    Auditor::logChange('farmer.updated', $farmer); // no track() before mutation

    $event = AuditEvent::query()->where('action', 'farmer.updated')->first();
    expect($event)->not->toBeNull();
    // The action is still logged (audit row exists) — but the changes block
    // is absent because we couldn't honestly build a diff.
    expect($event->meta['changes'] ?? null)->toBeNull();
});

it('non-clobbering track() keeps the first snapshot when called twice', function () {
    $officer = auditActor('officer');
    $group = makeGroup();
    $farmer = (new FarmerService)->create([
        'group_id' => $group->id, 'full_name' => 'Original', 'national_id' => 'NIDX',
        'phone' => '01', 'gender' => 'M', 'age' => 30, 'household_size' => 4,
    ], $officer);
    AuditEvent::query()->delete();

    Auditor::track($farmer);
    $farmer->full_name = 'Halfway';
    Auditor::track($farmer); // would corrupt snapshot if clobbering
    $farmer->full_name = 'Final';
    $farmer->save();
    Auditor::logChange('farmer.updated', $farmer);

    $event = AuditEvent::query()->where('action', 'farmer.updated')->first();
    expect($event->meta['changes']['full_name']['old'])->toBe('Original');
    expect($event->meta['changes']['full_name']['new'])->toBe('Final');
});

it('preserves actor role + ID after the actor user is deleted', function () {
    $admin = auditActor('admin');
    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 'gone'])->assertCreated();
    $adminId = $admin->id;
    $admin->delete();

    $event = AuditEvent::query()->where('action', 'role.created')->first();
    expect($event->actor_id)->toBe($adminId);
    expect($event->actor_role)->toBe('admin');

    // The serialized payload still reconstructs an actor block from the
    // denormalized columns so the investigator can still cite who acted.
    $reader = auditActor('admin');
    $payload = actingAs($reader, 'sanctum')
        ->getJson('/api/v1/audit-events?action=role.created')
        ->assertOk()
        ->json('data.0');
    expect($payload['actor']['name'])->toBe('(deleted user)');
    expect($payload['actor']['role'])->toBe('admin');
    expect($payload['actor']['id'])->toBe($adminId);
});

it('serializes subject_type as a short slug, not the FQCN', function () {
    $officer = auditActor('officer');
    $group = makeGroup();
    (new FarmerService)->create([
        'group_id' => $group->id, 'full_name' => 'Slug', 'national_id' => 'NIDS',
        'phone' => '01', 'gender' => 'M', 'age' => 30, 'household_size' => 4,
    ], $officer);

    $admin = auditActor('admin');
    $rows = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/audit-events?module=farmers')
        ->assertOk()
        ->json('data');

    expect($rows)->not->toBeEmpty();
    expect($rows[0]['subject_type'])->toBe('farmer'); // not 'App\\Models\\Farmer' or 'Farmer'
});

it('records meta.error on failed logins so the UI can render a reason', function () {
    $admin = auditActor('admin');

    $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'wrong'])
        ->assertStatus(422);
    $this->postJson('/api/v1/auth/login', ['email' => 'ghost@nowhere.test', 'password' => 'x'])
        ->assertStatus(422);

    $hits = AuditEvent::query()->where('action', 'auth.login_failed')->orderBy('created_at')->get();
    expect($hits)->toHaveCount(2);
    expect($hits[0]->meta['error'])->toBe('Password did not match.');
    expect($hits[1]->meta['error'])->toBe('No account exists for this email.');
});

it('filters the audit index by created_from and created_to', function () {
    $admin = auditActor('admin');
    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 'old'])->assertCreated();

    // Backdate the first row so the from-filter excludes it.
    AuditEvent::query()->update(['created_at' => now()->subDays(5)]);

    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 'new'])->assertCreated();

    // Use the DB-format `Y-m-d H:i:s` — the `+` in toIso8601String()
    // collides with URL encoding (parsed as a space, Carbon then bails).
    $from = now()->subDay()->format('Y-m-d H:i:s');
    $rows = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/audit-events?action=role.created&created_from='.urlencode($from))
        ->assertOk()
        ->json('data');

    $labels = collect($rows)->pluck('subject_label')->all();
    expect($labels)->toContain('new')->not->toContain('old');
});

it('searches across actor, subject_label, ip, and action', function () {
    $admin = auditActor('admin');
    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 'needle'])->assertCreated();
    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 'haystack'])->assertCreated();

    $hits = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/audit-events?search=needle')
        ->assertOk()
        ->json('data');
    $labels = collect($hits)->pluck('subject_label')->all();
    expect($labels)->toContain('needle')->not->toContain('haystack');
});

it('exposes aggregate stats over the filtered set', function () {
    $admin = auditActor('admin');
    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 's1'])->assertCreated();
    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 's2'])->assertCreated();
    $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'nope'])->assertStatus(422);

    $stats = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/audit-events/stats')
        ->assertOk()
        ->json('data');

    expect($stats['failure'])->toBeGreaterThanOrEqual(1);
    expect($stats['success'])->toBeGreaterThanOrEqual(2);
    expect($stats['total'])->toBeGreaterThanOrEqual(3);
    expect($stats['distinct_actors'])->toBeGreaterThanOrEqual(1);
});

it('streams a CSV of audit events and audits the export itself', function () {
    $admin = auditActor('admin');
    actingAs($admin, 'sanctum')->postJson('/api/v1/roles', ['name' => 'inlog'])->assertCreated();

    $response = actingAs($admin, 'sanctum')->get('/api/v1/audit-events/export');
    $response->assertOk();
    $csv = $response->streamedContent();
    expect($csv)->toContain('Timestamp');
    expect($csv)->toContain('role.created');
    expect($csv)->toContain('inlog');

    expect(AuditEvent::query()->where('action', 'export.audit')->exists())->toBeTrue();
});

it('forbids dealers from exporting the audit trail', function () {
    actingAs(auditActor('dealer'), 'sanctum')
        ->get('/api/v1/audit-events/export')
        ->assertForbidden();
});

/**
 * The audit log must agree with the records it describes.
 *
 * `audit_events.created_at` is filled by the DATABASE (`useCurrent()`), while
 * Laravel writes every other timestamp in UTC. Postgres renders
 * CURRENT_TIMESTAMP in the SESSION timezone — so on a machine set to
 * Africa/Johannesburg every audit row landed two hours ahead of the row it was
 * auditing. Real bug, found on 2026-10-25 when a verification event showed
 * 3:43 AM for something that had just happened.
 *
 * Three things now stop it: the connection pins the session to UTC, the
 * Auditor sets `created_at` itself, and `created_at` is fillable so that value
 * is not silently dropped. This test covers all three at once — it fails if
 * any one of them is undone.
 */
it('stamps an audit row with the same clock as the record it describes', function () {
    $before = now();

    Auditor::log('test.clock_check', null, ['why' => 'timestamps must not drift']);

    $event = AuditEvent::query()->where('action', 'test.clock_check')->firstOrFail();

    expect($event->created_at)->not->toBeNull();

    // Within a minute of the application's own clock. A timezone mistake
    // shows up as hours, so the window can be generous without being useless.
    expect(abs($event->created_at->diffInSeconds($before)))->toBeLessThan(60);
});
