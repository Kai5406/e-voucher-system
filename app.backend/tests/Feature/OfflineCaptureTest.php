<?php

use App\Models\Farmer;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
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

function offlineActor(): User
{
    $user = User::factory()->create();
    $user->assignRole('officer');

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function offlineGroup(array $overrides = []): Group
{
    return (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Chimwemwe Club',
        'type' => 'CLUB',
    ], $overrides));
}

/**
 * A group payload as the registration app would post it, `client_reference`
 * included.
 *
 * @return array<string, mixed>
 */
function offlineGroupPayload(string $reference): array
{
    return array_merge(testLocation(), [
        'client_reference' => $reference,
        'name' => 'Tikondane Club',
        'type' => 'CLUB',
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function offlineFarmerPayload(string $groupId, string $reference, array $overrides = []): array
{
    return array_merge([
        'client_reference' => $reference,
        'group_id' => $groupId,
        'full_name' => 'Ellen Nkhoma',
        'national_id' => 'MW99XY11',
        'phone' => '0991234567',
        'gender' => 'F',
        'age' => 41,
        'household_size' => 6,
        // Compulsory from a handset since October 2026. In the payload rather
        // than in each test, because it is now part of what the registration
        // app always sends — a test that leaves it out is not testing an older
        // client, it is testing a client that cannot exist.
        'gps_lat' => -13.9626,
        'gps_lng' => 33.7741,
    ], $overrides);
}

it('refuses a capture from a handset with no georeference', function () {
    // The point is the one field the officer cannot supply later: by the time
    // a 422 comes back they have left the village. So the app refuses first
    // and this is the server's copy of the same rule.
    $group = offlineGroup();
    $payload = offlineFarmerPayload($group->id, 'c1d2e3f4-a5b6-4789-9abc-def012345678');
    unset($payload['gps_lat'], $payload['gps_lng']);

    actingAs(offlineActor(), 'sanctum')
        ->postJson('/api/v1/farmers', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['gps_lat', 'gps_lng']);
});

it('still accepts a desk registration with no georeference', function () {
    // The console has no `client_reference`, because only a handset needs a
    // retry to be a replay. A clerk correcting a record from an office has no
    // honest point to give, and a required field there would teach somebody to
    // invent one.
    $group = offlineGroup();
    $payload = offlineFarmerPayload($group->id, 'unused');
    unset($payload['client_reference'], $payload['gps_lat'], $payload['gps_lng']);

    actingAs(offlineActor(), 'sanctum')
        ->postJson('/api/v1/farmers', $payload)
        ->assertCreated();
});

it('creates a farmer on first push and replays it on retry', function () {
    $group = offlineGroup();
    $actor = offlineActor();
    $payload = offlineFarmerPayload($group->id, 'b0f1a2c3-d4e5-4678-9abc-def012345678');

    $first = actingAs($actor, 'sanctum')
        ->postJson('/api/v1/farmers', $payload)
        ->assertCreated();

    // The handset never saw the 201 and pushes the identical record again.
    $second = actingAs($actor, 'sanctum')
        ->postJson('/api/v1/farmers', $payload)
        ->assertOk();

    // 200 rather than 201 is how the device tells "created" from "already had".
    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and($second->json('data.farmer_code'))->toBe($first->json('data.farmer_code'))
        ->and(Farmer::count())->toBe(1);
});

it('does not reject a replay on the unique national id', function () {
    // The trap this whole mechanism exists for: the first push succeeded, so
    // the national ID is now taken — by the very row being retried. Without
    // the replay exemption the officer's device 422s forever and the record
    // is stranded on the handset.
    $group = offlineGroup();
    $actor = offlineActor();
    $payload = offlineFarmerPayload($group->id, 'ref-national-id');

    actingAs($actor, 'sanctum')->postJson('/api/v1/farmers', $payload)->assertCreated();

    actingAs($actor, 'sanctum')
        ->postJson('/api/v1/farmers', $payload)
        ->assertOk()
        ->assertJsonPath('data.national_id', 'MW99XY11');
});

it('does not reject a replay because the group is now full', function () {
    $group = offlineGroup(['max_members' => 1]);
    $actor = offlineActor();
    $payload = offlineFarmerPayload($group->id, 'ref-group-full');

    actingAs($actor, 'sanctum')->postJson('/api/v1/farmers', $payload)->assertCreated();

    // The group is at capacity now — because of this same farmer.
    actingAs($actor, 'sanctum')->postJson('/api/v1/farmers', $payload)->assertOk();

    // A genuinely new farmer still hits the ceiling.
    actingAs($actor, 'sanctum')
        ->postJson('/api/v1/farmers', offlineFarmerPayload($group->id, 'ref-someone-else', [
            'national_id' => 'MW77ZZ22',
            'full_name' => 'Peter Gondwe',
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('group_id');
});

it('does not reject a replay because the office role is taken', function () {
    $group = offlineGroup();
    $actor = offlineActor();
    $payload = offlineFarmerPayload($group->id, 'ref-office-role', ['office_role' => 'CHAIRPERSON']);

    actingAs($actor, 'sanctum')->postJson('/api/v1/farmers', $payload)->assertCreated();
    actingAs($actor, 'sanctum')->postJson('/api/v1/farmers', $payload)->assertOk();

    expect(Farmer::count())->toBe(1);
});

it('treats two different references as two farmers', function () {
    $group = offlineGroup();
    $actor = offlineActor();

    actingAs($actor, 'sanctum')
        ->postJson('/api/v1/farmers', offlineFarmerPayload($group->id, 'ref-one'))
        ->assertCreated();

    actingAs($actor, 'sanctum')
        ->postJson('/api/v1/farmers', offlineFarmerPayload($group->id, 'ref-two', [
            'national_id' => 'MW55AA33',
            'full_name' => 'Foster Kaunda',
        ]))
        ->assertCreated();

    expect(Farmer::count())->toBe(2);
});

it('still creates farmers with no reference at all', function () {
    // The web console posts without one — a browser form is a single online
    // submit with a human watching the outcome.
    $group = offlineGroup();

    actingAs(offlineActor(), 'sanctum')
        ->postJson('/api/v1/farmers', [
            'group_id' => $group->id,
            'full_name' => 'Alinafe Zimba',
            'national_id' => 'MW11BB44',
            'phone' => '0888777666',
            'gender' => 'F',
            'age' => 29,
            'household_size' => 3,
        ])
        ->assertCreated()
        ->assertJsonPath('data.client_reference', null);
});

it('rejects a reference that is not a plain key', function () {
    $group = offlineGroup();

    actingAs(offlineActor(), 'sanctum')
        ->postJson('/api/v1/farmers', offlineFarmerPayload($group->id, 'not a key <script>'))
        ->assertStatus(422)
        ->assertJsonValidationErrors('client_reference');
});

it('creates a group on first push and replays it on retry', function () {
    // Groups matter as much as farmers here: an officer forms the group and
    // registers its members in one offline sitting, so a retried push that
    // duplicated the group would strand every member under the wrong one.
    $actor = offlineActor();
    $actor->assignRole('admin');
    $payload = offlineGroupPayload('grp-ref-0001');

    $first = actingAs($actor, 'sanctum')
        ->postJson('/api/v1/groups', $payload)
        ->assertCreated();

    $second = actingAs($actor, 'sanctum')
        ->postJson('/api/v1/groups', $payload)
        ->assertOk();

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and($second->json('data.group_code'))->toBe($first->json('data.group_code'))
        ->and(Group::count())->toBe(1);
});
