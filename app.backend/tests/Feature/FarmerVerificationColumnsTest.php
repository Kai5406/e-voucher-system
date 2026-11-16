<?php

use App\Enums\RosterMatchMethod;
use App\Enums\RosterMatchState;
use App\Models\Farmer;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\User;
use App\Services\FarmerPhotoService;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use App\Support\Roster\RosterNormaliser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

/**
 * The farmers list during the verification exercise (2026-11-14): each row
 * says where the person stands against PMU's list, links to the line or to
 * the page that resolves it, and shows fingers, phone, a thumbnail and both
 * timestamps.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    Storage::fake(FarmerPhotoService::DISK);
});

function fcolUser(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function fcolFarmer(string $name, string $nid): Farmer
{
    static $n = 0;
    $n++;
    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Columns Club '.$n,
        'type' => 'CLUB',
    ]));

    return (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => $name,
        'national_id' => $nid,
        'phone' => '0888123456',
        'gender' => 'F',
        'age' => 40,
        'household_size' => 1,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function fcolLine(string $name, ?string $nid, array $overrides = []): RosterEntry
{
    static $row = 2;
    $location = testLocation();

    $entry = (new RosterEntry)->forceFill(array_merge([
        'source_file' => 'Final Balaka Data for upload.xlsx',
        'source_sheet' => 'Balaka',
        'source_row' => $row++,
        'source_fo_code' => 'BLK007',
        'source_fo_name' => 'Tigwirizane',
        'source_serial' => 'BLK007-0001',
        'source_name' => $name,
        'source_national_id' => $nid,
        'search_name' => RosterNormaliser::name($name),
        'search_national_id' => RosterNormaliser::nationalId($nid),
        'national_id_well_formed' => $nid !== null && strlen($nid) === 8,
        'gender' => 'F',
        'district_id' => $location['district_id'],
        'epa_id' => $location['epa_id'],
    ], $overrides));
    $entry->save();

    return $entry;
}

/**
 * Three people, one in each state against the list.
 *
 * @return array{on: Farmer, to_check: Farmer, not_on: Farmer, line: RosterEntry}
 */
function fcolThreeStates(): array
{
    $on = fcolFarmer('Grace Phiri', 'AB12CD34');
    $line = fcolLine('Grace Phiri', 'AB12CD34', [
        'farmer_id' => $on->id,
        'match_state' => RosterMatchState::MATCHED,
        'match_method' => RosterMatchMethod::NATIONAL_ID,
        'matched_at' => now(),
    ]);

    $toCheck = fcolFarmer('Jane Banda', 'R5R5GC4S');

    $notOn = fcolFarmer('Mary Tembo', 'XY98ZW76');
    $notOn->forceFill(['roster_checked_at' => now(), 'roster_check_note' => 'Searched the district.'])->save();

    return ['on' => $on, 'to_check' => $toCheck, 'not_on' => $notOn, 'line' => $line];
}

it('says where each farmer stands against the PMU list, with a link to the line', function () {
    $people = fcolThreeStates();

    $rows = collect(actingAs(fcolUser())->getJson('/api/v1/farmers')->assertOk()->json('data'))->keyBy('id');

    expect($rows[$people['on']->id]['roster_status'])->toBe('ON_LIST')
        ->and($rows[$people['on']->id]['roster_entry']['id'])->toBe($people['line']->id)
        ->and($rows[$people['on']->id]['roster_entry']['serial'])->toBe('BLK007-0001')
        ->and($rows[$people['to_check']->id]['roster_status'])->toBe('TO_CHECK')
        ->and($rows[$people['to_check']->id]['roster_entry'])->toBeNull()
        ->and($rows[$people['not_on']->id]['roster_status'])->toBe('NOT_ON_LIST')
        ->and($rows[$people['not_on']->id]['roster_check_note'])->toBe('Searched the district.');
});

it('carries phone, fingerprints against the target, and both timestamps', function () {
    fcolFarmer('Grace Phiri', 'AB12CD34');

    $row = actingAs(fcolUser())->getJson('/api/v1/farmers')->assertOk()->json('data.0');

    expect($row['phone'])->toBe('0888123456')
        ->and($row['fingerprint_count'])->toBe(0)
        ->and($row['fingerprints_required'])->toBe(config('biometrics.required_fingers', 3))
        ->and($row['created_at'])->not->toBeNull()
        ->and($row['updated_at'])->not->toBeNull();
});

it('filters to those still to check, and to those found not on the list', function () {
    $people = fcolThreeStates();
    $user = fcolUser();

    expect(actingAs($user)->getJson('/api/v1/farmers?on_list=to_check')->json('data.*.id'))->toBe([$people['to_check']->id])
        ->and(actingAs($user)->getJson('/api/v1/farmers?on_list=not_on')->json('data.*.id'))->toBe([$people['not_on']->id])
        ->and(actingAs($user)->getJson('/api/v1/farmers?on_list=no')->json('data'))->toHaveCount(2)
        ->and(actingAs($user)->getJson('/api/v1/farmers?fingers=none')->json('data'))->toHaveCount(3);
});

it('opens one farmer\'s case with the lines that might be theirs', function () {
    $farmer = fcolFarmer('Jane Banda', 'R5R5GC4S');
    fcolLine('Jane Banda', null);

    $case = actingAs(fcolUser())->getJson("/api/v1/roster/reconcile/{$farmer->id}")->assertOk()->json('data');

    expect($case['status'])->toBe('TO_CHECK')
        ->and($case['farmer']['id'])->toBe($farmer->id)
        ->and($case['candidates'][0]['entry']['name'])->toBe('Jane Banda');
});

it('shows a matched farmer\'s line and offers no candidates', function () {
    $people = fcolThreeStates();

    $case = actingAs(fcolUser())->getJson("/api/v1/roster/reconcile/{$people['on']->id}")->assertOk()->json('data');

    expect($case['status'])->toBe('ON_LIST')
        ->and($case['entry']['id'])->toBe($people['line']->id)
        ->and($case['candidates'])->toBe([]);
});

it('shows who decided a farmer is not on the list, and why', function () {
    $people = fcolThreeStates();

    $case = actingAs(fcolUser())->getJson("/api/v1/roster/reconcile/{$people['not_on']->id}")->assertOk()->json('data');

    expect($case['status'])->toBe('NOT_ON_LIST')
        ->and($case['checked']['note'])->toBe('Searched the district.');
});

it('serves a list thumbnail a fraction of the portrait\'s size', function () {
    $farmer = fcolFarmer('Grace Phiri', 'AB12CD34');
    $admin = fcolUser();
    actingAs($admin)->post("/api/v1/farmers/{$farmer->id}/photo", [
        'photo' => UploadedFile::fake()->image('portrait.jpg', 240, 320),
    ])->assertCreated();

    $thumb = actingAs($admin)->get("/api/v1/farmers/{$farmer->id}/photo?size=thumb")->assertOk();
    [$width, $height] = getimagesizefromstring($thumb->getContent());

    expect($thumb->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and([$width, $height])->toBe([FarmerPhotoService::THUMB_WIDTH, FarmerPhotoService::THUMB_HEIGHT]);
});

it('keeps a photograph from a phone whose clock runs fast, stamped at the server\'s time', function () {
    // Two portraits were lost on 2026-11-14: the shutter time was a few
    // seconds in the future, the server refused, and the phone dropped them.
    $farmer = fcolFarmer('Grace Phiri', 'AB12CD34');

    actingAs(fcolUser())->post("/api/v1/farmers/{$farmer->id}/photo", [
        'photo' => UploadedFile::fake()->image('portrait.jpg', 240, 320),
        'captured_at' => now()->addMinutes(5)->toIso8601String(),
    ])->assertCreated();

    expect($farmer->fresh()->photo_captured_at->lessThanOrEqualTo(now()))->toBeTrue();
});

it('names who registered a farmer on their own page, and counts their fingers', function () {
    $farmer = fcolFarmer('Grace Phiri', 'AB12CD34');
    $officer = fcolUser();
    $farmer->forceFill(['registered_by_id' => $officer->id])->save();

    $shown = actingAs(fcolUser())->getJson("/api/v1/farmers/{$farmer->id}")->assertOk()->json('data');

    expect($shown['registered_by']['name'])->toBe($officer->name)
        ->and($shown['fingerprint_count'])->toBe(0);
});

it('shows the verified farmer on the PMU line\'s own page', function () {
    $people = fcolThreeStates();

    $line = actingAs(fcolUser())->getJson("/api/v1/roster/{$people['line']->id}")->assertOk()->json('data');

    expect($line['farmer']['id'])->toBe($people['on']->id)
        ->and($line['farmer']['phone'])->toBe('0888123456')
        ->and($line['farmer']['has_photo'])->toBeFalse()
        ->and($line['farmer']['fingerprint_count'])->toBe(0)
        ->and($line['farmer']['group_name'])->not->toBeNull();
});

it('lists one farmer\'s vouchers only', function () {
    $farmer = fcolFarmer('Grace Phiri', 'AB12CD34');

    actingAs(fcolUser())->getJson("/api/v1/vouchers?farmer_id={$farmer->id}")
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});
