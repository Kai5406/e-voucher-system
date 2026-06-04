<?php

use App\Models\AuditEvent;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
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
    return (new GroupService)->create([
        'name' => 'Test Club',
        'type' => 'CLUB',
        'district' => 'Lilongwe',
        'epa' => 'Area 18',
        'leader_name' => 'L',
        'leader_national_id' => 'LN1',
        'leader_phone' => '0999',
    ]);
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
