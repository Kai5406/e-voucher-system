<?php

use App\Enums\RosterMatchMethod;
use App\Enums\RosterMatchState;
use App\Models\Farmer;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\User;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use App\Support\Roster\RosterNormaliser;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

/**
 * The matching queue (2026-11-03): verified farmers who did not meet their
 * line on PMU's list in the field, matched afterwards at the office. It
 * ranks; a person confirms.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function mqUser(string $role = 'officer'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function mqLine(string $name, ?string $nid, array $overrides = []): RosterEntry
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
        'national_id_well_formed' => $nid !== null && strlen($nid) === 8,
        'gender' => 'F',
        'district_id' => $location['district_id'],
        'epa_id' => $location['epa_id'],
    ], $overrides));
}

function mqFarmer(string $name = 'Jane Banda', string $nid = 'R5R5GC4S'): Farmer
{
    static $n = 0;
    $n++;
    $group = (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Reconcile Club '.$n,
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

function mqQueue(?User $user = null): array
{
    return actingAs($user ?? mqUser())->getJson('/api/v1/roster/reconcile')->assertOk()->json();
}

it('lists verified farmers with no line, each with candidates', function () {
    mqFarmer();
    mqLine('Jane Banda', null); // the list has no ID for her

    $queue = mqQueue();

    expect($queue['meta']['total'])->toBe(1)
        ->and($queue['data'][0]['candidates'][0]['entry']['name'])->toBe('Jane Banda')
        ->and($queue['data'][0]['candidates'][0]['reasons'])->toContain('Name matches exactly');
});

it('finds an ID typed with look-alike characters', function () {
    mqFarmer('Jane Banda', 'R5R5GC4S');
    mqLine('Someone Else', 'RSR5GC4S'); // S for 5

    $top = mqQueue()['data'][0]['candidates'][0];

    expect($top['reasons'][0])->toContain('look-alike');
});

it('finds an ID with a swapped pair or one wrong character', function () {
    mqFarmer('Jane Banda', 'WTNYDWC4');
    mqLine('Other Person', 'WTNYWDC4'); // D and W swapped
    mqLine('Third Person', 'WTNYDWC9'); // last character wrong

    $reasons = collect(mqQueue()['data'][0]['candidates'])->pluck('reasons')->flatten()->all();

    expect(array_filter($reasons, fn ($r) => $r === 'National ID differs by one character'))->toHaveCount(2);
});

it('allows for a name spelled differently', function () {
    mqFarmer('Chikondi Banda', 'AA11BB22');
    mqLine('Chikhondi Bandah', null);

    $top = mqQueue()['data'][0]['candidates'][0];

    expect($top['reasons'])->toContain('Name matches allowing for spelling');
});

it('looks across the whole district, not only the farmer\'s FO', function () {
    mqFarmer('Jane Banda', 'R5R5GC4S');
    mqLine('Jane Banda', 'R5R5GC4S', ['source_fo_code' => 'BLK099', 'source_fo_name' => 'Elsewhere']);

    expect(mqQueue()['data'][0]['candidates'][0]['score'])->toBeGreaterThanOrEqual(100);
});

it('shows nobody for a farmer with nothing in common with the list', function () {
    mqFarmer('Jane Banda', 'R5R5GC4S');
    mqLine('Peter Mwale', 'ZZ99YY88');

    expect(mqQueue()['data'][0]['candidates'])->toBe([]);
});

it('never binds by itself, however strong the candidate', function () {
    mqFarmer('Jane Banda', 'R5R5GC4S');
    $line = mqLine('Jane Banda', 'R5R5GC5S');

    mqQueue();

    expect($line->fresh()->match_state)->toBe(RosterMatchState::UNMATCHED)
        ->and($line->fresh()->farmer_id)->toBeNull();
});

it('confirms a match with a note, and the farmer leaves the queue', function () {
    $farmer = mqFarmer();
    $line = mqLine('Jane Banda', null);
    $officer = mqUser();

    actingAs($officer)->postJson("/api/v1/roster/reconcile/{$farmer->id}/confirm", [
        'roster_entry_id' => $line->id,
        'note' => 'Same name and FO; the list has no ID.',
    ])->assertOk()->assertJsonPath('data.match_method', 'OFFICE');

    expect($line->fresh()->farmer_id)->toBe($farmer->id)
        ->and($line->fresh()->matched_by_id)->toBe($officer->id)
        ->and(mqQueue()['meta']['total'])->toBe(0);
});

it('refuses a confirm with no note', function () {
    $farmer = mqFarmer();
    $line = mqLine('Jane Banda', null);

    actingAs(mqUser())->postJson("/api/v1/roster/reconcile/{$farmer->id}/confirm", [
        'roster_entry_id' => $line->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('note');
});

it('marks a farmer not on the list, and can put them back', function () {
    $farmer = mqFarmer();

    actingAs(mqUser())->postJson("/api/v1/roster/reconcile/{$farmer->id}/not-on-list", [
        'note' => 'Searched by name and ID across Balaka.',
    ])->assertOk();

    expect(mqQueue()['meta']['total'])->toBe(0)
        ->and($farmer->fresh()->roster_check_note)->toBe('Searched by name and ID across Balaka.');

    actingAs(mqUser())->postJson("/api/v1/roster/reconcile/{$farmer->id}/reopen")->assertOk();

    expect(mqQueue()['meta']['total'])->toBe(1);
});

it('lets an observer read the queue but not decide', function () {
    $farmer = mqFarmer();
    $line = mqLine('Jane Banda', null);
    $mne = mqUser('mne');

    mqQueue($mne);

    actingAs($mne)->postJson("/api/v1/roster/reconcile/{$farmer->id}/confirm", [
        'roster_entry_id' => $line->id,
        'note' => 'x',
    ])->assertForbidden();
});

it('records the office method label', function () {
    expect(RosterMatchMethod::OFFICE->label())->toBe('Confirmed at the office')
        ->and(RosterMatchMethod::OFFICE->needsNote())->toBeTrue();
});
