<?php

use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\Season;
use App\Models\User;
use App\Models\Voucher;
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
    return array_merge(testLocation(), [
        'name' => 'Chimwemwe Club',
        'type' => 'CLUB',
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
    // PMU, November 2026: group size is open. No limit unless one is set.
    expect($response->json('data.max_members'))->toBeNull();
});

it('validates required group fields', function () {
    actingAs(actorWith('admin'), 'sanctum')
        ->postJson('/api/v1/groups', ['type' => 'INVALID'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name', 'type', 'district_id', 'epa_id'])
        // Office bearers are not group fields any more — they are members
        // holding an office — so they must not be demanded at group creation.
        // A newly formed group has no members yet.
        ->assertJsonMissingValidationErrors([
            'chairperson_name', 'secretary_name', 'treasurer_name',
        ]);
});

it('creates a group with no leadership and reports which offices are vacant', function () {
    $response = actingAs(actorWith('admin'), 'sanctum')
        ->postJson('/api/v1/groups', groupPayload())
        ->assertCreated();

    expect($response->json('data.leadership_complete'))->toBeFalse()
        ->and($response->json('data.leadership_missing'))
        ->toBe(['CHAIRPERSON', 'SECRETARY', 'TREASURER'])
        ->and($response->json('data.office_bearers.CHAIRPERSON'))->toBeNull();
});

it('reports leadership from the members who hold an office', function () {
    $admin = actorWith('admin');
    $group = (new GroupService)->create(groupPayload(), $admin);

    $chair = Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'F-CHAIR1',
        'full_name' => 'Mary Banda',
        'national_id' => 'AB12CD34',
        'phone' => '0999000111',
        'gender' => 'F',
        'age' => 44,
        'household_size' => 6,
        'office_role' => 'CHAIRPERSON',
        'validation_status' => 'VALIDATED',
    ]);
    Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'F-SEC001',
        'full_name' => 'Grace Phiri',
        'national_id' => 'EF56GH78',
        'phone' => '0999000222',
        'gender' => 'F',
        'age' => 38,
        'household_size' => 4,
        'office_role' => 'SECRETARY',
        'validation_status' => 'VALIDATED',
    ]);

    $response = actingAs($admin, 'sanctum')
        ->getJson("/api/v1/groups/{$group->id}")
        ->assertOk();

    expect($response->json('data.office_bearers.CHAIRPERSON.farmer_id'))->toBe($chair->id)
        ->and($response->json('data.office_bearers.CHAIRPERSON.name'))->toBe('Mary Banda')
        ->and($response->json('data.office_bearers.CHAIRPERSON.phone'))->toBe('0999000111')
        ->and($response->json('data.office_bearers.TREASURER'))->toBeNull()
        ->and($response->json('data.leadership_missing'))->toBe(['TREASURER'])
        ->and($response->json('data.leadership_complete'))->toBeFalse();
});

it('finds a group by the name of the member who chairs it', function () {
    $admin = actorWith('admin');
    $group = (new GroupService)->create(groupPayload(), $admin);

    Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'F-CHAIR2',
        'full_name' => 'Chimwemwe Nyirenda',
        'national_id' => 'LQ77NN22',
        'phone' => '0993334455',
        'gender' => 'M',
        'age' => 51,
        'household_size' => 5,
        'office_role' => 'CHAIRPERSON',
    ]);

    // Searching by a leader's name used to hit a column on the group. It now
    // has to reach through to the member holding the office.
    $response = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/groups?search=Nyirenda')
        ->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.id'))->toBe($group->id);
});

it('starts new groups as PENDING and lets an officer validate them', function () {
    $officer = actorWith('officer');
    $group = (new GroupService)->create(groupPayload(), $officer);

    expect($group->validation_status)->toBe('PENDING');

    actingAs($officer, 'sanctum')
        ->postJson("/api/v1/groups/{$group->id}/validate", ['note' => 'Verified at community meeting'])
        ->assertOk()
        ->assertJsonPath('data.validation_status', 'VALIDATED')
        ->assertJsonPath('data.validation_note', 'Verified at community meeting');

    expect($group->fresh()->validated_by_id)->toBe($officer->id);
});

it('forbids users without groups.validate from validating a group', function () {
    $group = (new GroupService)->create(groupPayload(), actorWith('admin'));

    // dealer role has neither groups.update nor groups.validate
    actingAs(actorWith('dealer'), 'sanctum')
        ->postJson("/api/v1/groups/{$group->id}/validate")
        ->assertForbidden();
});

it('shows a group with enriched member payload (allocation status + voucher counts)', function () {
    $admin = actorWith('admin');
    $group = (new GroupService)->create(groupPayload(), $admin);

    // Two members: one will have a redeemed voucher (PARTIAL), one untouched.
    $farmerA = Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'FARM-A',
        'full_name' => 'Alice One',
        'national_id' => 'NID-A1',
        'phone' => '0888000001',
        'gender' => 'F',
        'age' => 32,
        'household_size' => 4,
        'validation_status' => 'VALIDATED',
    ]);
    Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'FARM-B',
        'full_name' => 'Bob Two',
        'national_id' => 'NID-B1',
        'phone' => '0888000002',
        'gender' => 'M',
        'age' => 41,
        'household_size' => 6,
        'validation_status' => 'PENDING',
    ]);

    $season = Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);
    $package = Package::create([
        'season_id' => $season->id, 'name' => 'NPK', 'type' => 'FERTILIZER', 'is_active' => true,
    ]);
    PackageItem::create([
        'package_id' => $package->id, 'input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50,
    ]);

    Voucher::create([
        'voucher_code' => 'V-RED-1',
        'season_id' => $season->id,
        'package_id' => $package->id,
        'package_type' => 'FERTILIZER',
        'farmer_id' => $farmerA->id,
        'group_id' => $group->id,
        'status' => 'REDEEMED',
        'issued_at' => now()->subDay(),
        'redeemed_at' => now(),
    ]);

    $response = actingAs($admin, 'sanctum')->getJson("/api/v1/groups/{$group->id}");

    $response->assertOk()
        ->assertJsonPath('data.farmers_count', 2)
        ->assertJsonPath('data.redeemed_vouchers_count', 1);

    // The season offers fertilizer and nothing else, so one fertilizer
    // voucher is everything there is to get.
    $members = collect($response->json('data.farmers'))->keyBy('farmer_code');
    expect($members['FARM-A']['allocation_status'])->toBe('FULL');
    expect($members['FARM-B']['allocation_status'])->toBe('NONE');
    // Demographic/biometric fields are now present on each member.
    expect($members['FARM-A']['gender'])->toBe('F');
    expect($members['FARM-A'])->toHaveKeys(['age', 'household_size', 'disability_status', 'biometric_ref']);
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

it('takes an FO code typed on the form, tidied to capitals', function () {
    actingAs(actorWith('officer'), 'sanctum')
        ->postJson('/api/v1/groups', groupPayload(['group_code' => ' blk042 ']))
        ->assertCreated()
        ->assertJsonPath('data.group_code', 'BLK042');
});

it('refuses an FO code another group has, or with odd characters', function () {
    $officer = actorWith('officer');
    actingAs($officer, 'sanctum')->postJson('/api/v1/groups', groupPayload(['group_code' => 'BLK042']))->assertCreated();

    actingAs($officer, 'sanctum')
        ->postJson('/api/v1/groups', groupPayload(['name' => 'Other', 'group_code' => 'BLK042']))
        ->assertStatus(422)->assertJsonValidationErrors('group_code');

    actingAs($officer, 'sanctum')
        ->postJson('/api/v1/groups', groupPayload(['name' => 'Other', 'group_code' => 'BLK 042!']))
        ->assertStatus(422)->assertJsonValidationErrors('group_code');
});

it('lets an FO code be changed on edit, and keeps it when the field is left blank', function () {
    $group = (new GroupService)->create(groupPayload());

    actingAs(actorWith('officer'), 'sanctum')
        ->putJson("/api/v1/groups/{$group->id}", groupPayload(['group_code' => 'BLK099']))
        ->assertOk()->assertJsonPath('data.group_code', 'BLK099');

    actingAs(actorWith('officer'), 'sanctum')
        ->putJson("/api/v1/groups/{$group->id}", groupPayload(['group_code' => '']))
        ->assertOk()->assertJsonPath('data.group_code', 'BLK099');
});

it('keeps the FO code of a group on the PMU list', function () {
    $group = (new GroupService)->create(groupPayload(['group_code' => 'MZS014']));
    RosterEntry::create([
        'source_file' => 'SAPP_II.xlsx',
        'source_sheet' => 'Mzimba South',
        'source_row' => 2,
        'source_fo_code' => 'MZS014',
        'source_fo_name' => 'Chipalato',
        'source_serial' => '0001',
        'source_name' => 'Jane Banda',
    ]);

    actingAs(actorWith('officer'), 'sanctum')
        ->putJson("/api/v1/groups/{$group->id}", groupPayload(['group_code' => 'MZS999']))
        ->assertStatus(422)->assertJsonValidationErrors('group_code');

    // Saving the same code, or the rest of the form, is fine.
    actingAs(actorWith('officer'), 'sanctum')
        ->putJson("/api/v1/groups/{$group->id}", groupPayload(['name' => 'Renamed', 'group_code' => 'MZS014']))
        ->assertOk();
    expect($group->fresh()->group_code)->toBe('MZS014');
});
