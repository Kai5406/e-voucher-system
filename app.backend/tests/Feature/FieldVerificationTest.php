<?php

use App\Enums\FingerPosition;
use App\Enums\TemplateFormat;
use App\Models\Farmer;
use App\Models\FarmerFingerprint;
use App\Models\Group;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\User;
use App\Services\FarmerService;
use App\Services\FoGroupService;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use App\Support\Roster\RosterNormaliser;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Field verification and the fingerprint desk (2026-10-31).
 *
 * The handset scans a card and asks whether that person is on PMU's list;
 * the FO on the list is the group; a finger the handset could not read is
 * taken at a PC, and the PC must say how it knew it was the same person.
 */
beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function fvUser(string $role = 'officer'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function fvLine(string $name, ?string $nid, array $overrides = []): RosterEntry
{
    static $row = 2;
    $location = testLocation();

    return RosterEntry::create(array_merge([
        'source_file' => 'Final Balaka Data for upload.xlsx',
        'source_sheet' => 'Balaka',
        'source_row' => $row++,
        'source_fo_code' => 'BLK007',
        'source_fo_name' => 'Tigwirizane',
        'source_serial' => '0001',
        'source_name' => $name,
        'source_national_id' => $nid,
        'search_name' => RosterNormaliser::name($name),
        'search_national_id' => RosterNormaliser::nationalId($nid),
        'national_id_well_formed' => true,
        'gender' => 'F',
        'district_id' => $location['district_id'],
        'epa_id' => $location['epa_id'],
    ], $overrides));
}

function fvFarmer(string $nid = 'R5R5GC4S', ?string $photo = 'farmer-photos/2026/10/x.jpg'): Farmer
{
    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Desk Test Club',
        'type' => 'CLUB',
    ]));

    $farmer = (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'Jane Banda',
        'national_id' => $nid,
        'phone' => '0888123456',
        'gender' => 'F',
        'age' => 40,
        'household_size' => 1,
    ]);

    $farmer->forceFill(['photo_path' => $photo])->save();

    return $farmer;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function fvFinger(array $overrides = []): array
{
    return array_merge([
        'finger' => FingerPosition::RIGHT_THUMB->value,
        'template_format' => TemplateFormat::ISO_19794_2->value,
        'template' => base64_encode(str_repeat('d', 380)),
        'quality' => 71,
        'device_serial' => 'H39260503241',
    ], $overrides);
}

/*
| FO groups
*/

it('makes one group per FO on the list, once', function () {
    fvLine('Jane Banda', 'R5R5GC4S');
    fvLine('Mary Phiri', 'AB12CD34');
    fvLine('Grace Moyo', 'ZZ99YY88', ['source_fo_code' => 'BLK008', 'source_fo_name' => 'Chikondi']);

    $first = app(FoGroupService::class)->ensureForRoster();
    $again = app(FoGroupService::class)->ensureForRoster();

    expect($first)->toBe(['created' => 2, 'existing' => 0])
        ->and($again)->toBe(['created' => 0, 'existing' => 2]);

    $group = Group::query()->where('group_code', 'BLK007')->sole();
    expect($group->name)->toBe('Tigwirizane')
        ->and($group->max_members)->toBe(FoGroupService::FO_MAX_MEMBERS)
        ->and($group->validation_status)->toBe('VALIDATED');
});

it('lists the FOs with their group for the handset', function () {
    fvLine('Jane Banda', 'R5R5GC4S');
    app(FoGroupService::class)->ensureForRoster();

    $response = actingAs(fvUser())->getJson('/api/v1/verification/fos')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.fo_code'))->toBe('BLK007')
        ->and($response->json('data.0.group_id'))->toBe(Group::query()->where('group_code', 'BLK007')->value('id'))
        ->and($response->json('data.0.members_on_list'))->toBe(1);
});

/*
| Lookup
*/

it('finds a scanned card on the list, with the FO group to join', function () {
    fvLine('Jane Banda', 'R5R5GC4S');
    app(FoGroupService::class)->ensureForRoster();

    $response = actingAs(fvUser())->postJson('/api/v1/verification/lookup', [
        'national_id' => 'r5r5gc4s',
        'name' => 'JANE BANDA',
        'gender' => 'F',
    ])->assertOk();

    expect($response->json('data.verified'))->toBeNull()
        ->and($response->json('data.candidates.0.entry.fo_code'))->toBe('BLK007')
        ->and($response->json('data.candidates.0.group_id'))->not->toBeNull()
        ->and($response->json('data.candidates.0.reasons'))->toContain('National ID matches exactly');
});

it('says when a card has no line on the list, and refuses nobody', function () {
    actingAs(fvUser())->postJson('/api/v1/verification/lookup', [
        'national_id' => 'QQ11WW22',
        'name' => 'Nobody Listed',
    ])->assertOk()
        ->assertJsonPath('data.verified', null)
        ->assertJsonPath('data.candidates', []);
});

it('says when this person was already verified, so nobody is captured twice', function () {
    fvFarmer('R5R5GC4S');

    actingAs(fvUser())->postJson('/api/v1/verification/lookup', ['national_id' => 'R5R5GC4S'])
        ->assertOk()
        ->assertJsonPath('data.verified.full_name', 'Jane Banda')
        ->assertJsonPath('data.verified.has_photo', true)
        ->assertJsonPath('data.verified.fingerprint_count', 0);
});

/*
| The desk queue and the SAPP decision list
*/

it('queues only the people still short of fingers', function () {
    $short = fvFarmer('R5R5GC4S');
    $done = fvFarmer('AB12CD34');

    foreach ([FingerPosition::RIGHT_THUMB, FingerPosition::LEFT_THUMB, FingerPosition::RIGHT_INDEX] as $i => $finger) {
        actingAs(fvUser())->postJson("/api/v1/farmers/{$done->id}/fingerprints", fvFinger([
            'finger' => $finger->value,
            'template' => base64_encode(str_repeat(chr(97 + $i), 380)),
        ]))->assertCreated();
    }

    $ids = collect(actingAs(fvUser())->getJson('/api/v1/farmers?fingers=pending')->assertOk()->json('data'))
        ->pluck('id');

    expect($ids)->toContain($short->id)->not->toContain($done->id);
});

it('reads "today" on the desk as a Malawi day, so a 1 a.m. verification is in it', function () {
    // 01:00 in Malawi on 26 November is 23:00 UTC on the 25th.
    $this->travelTo(Carbon\Carbon::parse('2026-11-25 23:00:00', 'UTC'));
    $late = fvFarmer('R5R5GC4S');
    $this->travelTo(Carbon\Carbon::parse('2026-11-25 21:30:00', 'UTC'));
    $yesterday = fvFarmer('AB12CD34');
    $this->travelBack();

    $ids = collect(actingAs(fvUser())->getJson('/api/v1/farmers?fingers=pending&since=2026-11-26')->assertOk()->json('data'))
        ->pluck('id');

    expect($ids)->toContain($late->id)->not->toContain($yesterday->id);
});

it('lists the people who are not on the PMU list, for SAPP to decide', function () {
    $listed = fvFarmer('R5R5GC4S');
    $unlisted = fvFarmer('AB12CD34');
    fvLine('Jane Banda', 'R5R5GC4S')->forceFill(['farmer_id' => $listed->id, 'match_state' => 'MATCHED'])->save();

    $ids = collect(actingAs(fvUser('admin'))->getJson('/api/v1/farmers?on_list=no')->assertOk()->json('data'))
        ->pluck('id');

    expect($ids)->toContain($unlisted->id)->not->toContain($listed->id);
});

/*
| The desk identity check
*/

it('refuses a desk capture that does not say how the person was known', function () {
    $farmer = fvFarmer();

    actingAs(fvUser())->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", fvFinger(['captured_via' => 'DESK']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('identity_check');
});

it('refuses a face check for somebody with no photo on file', function () {
    $farmer = fvFarmer('R5R5GC4S', null);

    actingAs(fvUser())->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", fvFinger([
        'captured_via' => 'DESK',
        'identity_check' => 'PHOTO',
    ]))->assertUnprocessable()->assertJsonValidationErrors('identity_check');
});

it('refuses a typed National ID that is not the one on file', function () {
    $farmer = fvFarmer('R5R5GC4S', null);

    actingAs(fvUser())->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", fvFinger([
        'captured_via' => 'DESK',
        'identity_check' => 'NATIONAL_ID',
        'confirm_national_id' => 'R5R5GC45',
    ]))->assertUnprocessable()->assertJsonValidationErrors('confirm_national_id');
});

it('takes a desk finger after a face check, and records how', function () {
    $farmer = fvFarmer();

    actingAs(fvUser())->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", fvFinger([
        'captured_via' => 'desk',
        'identity_check' => 'photo',
    ]))->assertCreated();

    $print = FarmerFingerprint::query()->where('farmer_id', $farmer->id)->sole();
    expect($print->captured_via)->toBe('DESK')->and($print->identity_check)->toBe('PHOTO');
});

it('takes a desk finger after the National ID was typed from the card', function () {
    $farmer = fvFarmer('R5R5GC4S', null);

    actingAs(fvUser())->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", fvFinger([
        'captured_via' => 'DESK',
        'identity_check' => 'NATIONAL_ID',
        'confirm_national_id' => 'r5r5 gc4s',
    ]))->assertCreated();

    expect(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->value('identity_check'))->toBe('NATIONAL_ID');
});

it('marks a handset capture as one, so the two can be told apart', function () {
    $farmer = fvFarmer();

    actingAs(fvUser())->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", fvFinger())->assertCreated();

    expect(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->value('captured_via'))->toBe('HANDSET');
});

it('accepts a finger the handset collected from a remote PC, marked as such', function () {
    $farmer = fvFarmer();

    actingAs(fvUser())->postJson("/api/v1/farmers/{$farmer->id}/fingerprints", fvFinger(['captured_via' => 'REMOTE_PC']))
        ->assertCreated();

    expect(FarmerFingerprint::query()->where('farmer_id', $farmer->id)->value('captured_via'))->toBe('REMOTE_PC');
});
