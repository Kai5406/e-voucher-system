<?php

use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function actorWith(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function groupPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Chimwemwe Club',
        'type' => 'CLUB',
        'district' => 'Lilongwe',
        'epa' => 'Area 18',
        'section' => 'Kawale',
        'leader_name' => 'Mary Banda',
        'leader_national_id' => 'AB12CD34',
        'leader_phone' => '0999000111',
    ], $overrides);
}

it('lets an officer list groups', function () {
    actingAs(actorWith('officer'), 'sanctum')
        ->getJson('/api/v1/groups')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

it('lets an officer create a group and auto-generates a code', function () {
    $response = actingAs(actorWith('officer'), 'sanctum')
        ->postJson('/api/v1/groups', groupPayload());

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Chimwemwe Club')
        ->assertJsonPath('data.type', 'CLUB')
        ->assertJsonPath('data.status', 'ACTIVE');

    expect($response->json('data.group_code'))->toStartWith('GR-');
    expect($response->json('data.max_members'))->toBe(25);
});

it('validates required group fields', function () {
    actingAs(actorWith('admin'), 'sanctum')
        ->postJson('/api/v1/groups', ['type' => 'INVALID'])
        ->assertStatus(422)
        ->assertJsonValidationErrors([
            'name', 'type', 'district', 'epa', 'leader_name', 'leader_national_id', 'leader_phone',
        ]);
});

it('lets an admin update a group', function () {
    $admin = actorWith('admin');
    $group = (new GroupService)->create(groupPayload(), $admin);

    actingAs($admin, 'sanctum')
        ->putJson("/api/v1/groups/{$group->id}", groupPayload(['name' => 'Renamed Club']))
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed Club');
});

it('lets an admin delete a group', function () {
    $admin = actorWith('admin');
    $group = (new GroupService)->create(groupPayload(), $admin);

    actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/groups/{$group->id}")
        ->assertNoContent();

    expect(Group::find($group->id))->toBeNull();
});

it('forbids dealers from listing groups (no groups.view)', function () {
    actingAs(actorWith('dealer'), 'sanctum')->getJson('/api/v1/groups')->assertForbidden();
});

it('lets M&E read groups (oversight) but not modify them', function () {
    $mne = actorWith('mne');

    actingAs($mne, 'sanctum')->getJson('/api/v1/groups')->assertOk();

    actingAs($mne, 'sanctum')
        ->postJson('/api/v1/groups', groupPayload())
        ->assertForbidden();
});

it('rejects unauthenticated access', function () {
    getJson('/api/v1/groups')->assertUnauthorized();
});
