<?php

use App\Enums\ImportMode;
use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Enums\RosterMatchMethod;
use App\Enums\RosterMatchState;
use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\ImportBatch;
use App\Models\Region;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\Section;
use App\Models\User;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use App\Support\Roster\RosterNormaliser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function rosterActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function apiRosterLine(string $name, ?string $nid, array $overrides = []): RosterEntry
{
    static $row = 2;

    return RosterEntry::create(array_merge([
        'source_file' => 'SAPP_II.xlsx',
        'source_sheet' => 'Mzimba South',
        'source_row' => $row++,
        'source_fo_code' => 'MZS014',
        'source_fo_name' => 'Chipalato',
        'source_serial' => 'MZS014-0001',
        'source_name' => $name,
        'source_national_id' => $nid,
        'source_district' => 'Mzimba South',
        'source_epa' => 'Emfeni',
        'source_section' => 'Kanyika',
        'search_name' => RosterNormaliser::name($name),
        'search_national_id' => RosterNormaliser::nationalId($nid),
        'national_id_well_formed' => RosterNormaliser::nationalIdWellFormed(RosterNormaliser::nationalId($nid)),
        'gender' => 'M',
    ], $overrides));
}

function apiFarmer(string $name, string $nid): Farmer
{
    static $code = 1;

    $region = Region::firstOrCreate(['code' => 'REG-N'], ['name' => 'North']);
    $district = District::firstOrCreate(
        ['code' => 'MZS'],
        ['region_id' => $region->id, 'vote_code' => '915', 'name' => 'Mzimba South']
    );
    $epa = ExtensionPlanningArea::firstOrCreate(
        ['code' => 'EPA-EMFE'],
        ['district_id' => $district->id, 'name' => 'Emfeni']
    );
    $group = Group::firstOrCreate(
        ['group_code' => 'MZS014'],
        ['name' => 'Chipalato', 'type' => 'CLUB', 'district_id' => $district->id,
            'epa_id' => $epa->id, 'status' => 'ACTIVE', 'max_members' => 60]
    );

    return Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'FARM-'.str_pad((string) $code++, 4, '0', STR_PAD_LEFT),
        'full_name' => $name,
        'national_id' => $nid,
        'phone' => '08880000'.$code,
        'gender' => 'M',
        'age' => 40,
        'household_size' => 4,
        'validation_status' => 'VALIDATED',
    ]);
}

/* ─────────────────────────── suggest ──────────────────────────────────── */

it('answers a scan with ranked candidates and the reasons behind them', function () {
    $target = apiRosterLine('Lemson Ziwa', 'PDK119AW');
    apiRosterLine('Grace Banda', 'AA111111');

    $response = actingAs(rosterActor('officer'))
        ->postJson('/api/v1/roster/suggest', [
            'name' => 'Lemson Ziwa',
            'national_id' => 'PDK119AW',
            'fo_code' => 'MZS014',
            'gender' => 'male',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.0.entry.id', $target->id)
        ->assertJsonPath('data.0.entry.serial', 'MZS014-0001')
        ->assertJsonPath('data.0.entry.match_state', 'UNMATCHED');

    expect($response->json('data.0.reasons'))->toContain('National ID matches exactly');

    // The app shows "x of y still to find" without a second request.
    $response->assertJsonPath('meta.progress.total', 2)
        ->assertJsonPath('meta.progress.unmatched', 2);
});

it('shows the enumerator the typo rather than hiding it', function () {
    // The list has a 7-character ID; the card says something else. Seeing
    // both is what lets a human decide.
    apiRosterLine('Sella Ngwira', 'TSBS757');

    $response = actingAs(rosterActor('officer'))
        ->postJson('/api/v1/roster/suggest', [
            'name' => 'Sella Ngwira',
            'national_id' => 'H6AEQT1G',
            'fo_code' => 'MZS014',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.0.entry.national_id', 'TSBS757')
        ->assertJsonPath('data.0.entry.national_id_well_formed', false);
});

it('refuses a search with neither a name nor an ID', function () {
    actingAs(rosterActor('officer'))
        ->postJson('/api/v1/roster/suggest', ['fo_code' => 'MZS014'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name', 'national_id']);
});

it('accepts an odd national ID as a search term', function () {
    // A card that scans to something strange is exactly when searching
    // matters most, so the request must not be validated against the rule.
    apiRosterLine('Malita Chisi', 'MISSING');

    actingAs(rosterActor('officer'))
        ->postJson('/api/v1/roster/suggest', ['national_id' => 'X', 'name' => 'Malita Chisi'])
        ->assertOk();
});

/* ─────────────────────────── bind ─────────────────────────────────────── */

it('binds a farmer to a line and records who did it', function () {
    $entry = apiRosterLine('Lemson Ziwa', 'PDK119AW');
    $farmer = apiFarmer('Lemson Ziwa', 'PDK119AW');
    $actor = rosterActor('officer');

    actingAs($actor)
        ->postJson('/api/v1/roster/bind', [
            'roster_entry_id' => $entry->id,
            'farmer_id' => $farmer->id,
            'match_method' => 'NATIONAL_ID',
        ])
        ->assertOk()
        ->assertJsonPath('data.match_state', 'MATCHED')
        ->assertJsonPath('data.farmer_id', $farmer->id)
        ->assertJsonPath('data.matched_by.id', $actor->id);
});

it('demands a note on a manual bind', function () {
    $entry = apiRosterLine('Lemsen Ziwah', 'XXXXXXXX');
    $farmer = apiFarmer('Lemson Ziwa', 'PDK119AW');

    actingAs(rosterActor('officer'))
        ->postJson('/api/v1/roster/bind', [
            'roster_entry_id' => $entry->id,
            'farmer_id' => $farmer->id,
            'match_method' => 'MANUAL',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['match_note']);
});

it('refuses to bind a line that is already taken', function () {
    $entry = apiRosterLine('Grace Banda', 'AA111111');
    $first = apiFarmer('Grace Banda', 'AA111111');
    $second = apiFarmer('Grace Banda', 'CC333333');
    $actor = rosterActor('officer');

    actingAs($actor)->postJson('/api/v1/roster/bind', [
        'roster_entry_id' => $entry->id,
        'farmer_id' => $first->id,
        'match_method' => 'NATIONAL_ID',
    ])->assertOk();

    actingAs($actor)->postJson('/api/v1/roster/bind', [
        'roster_entry_id' => $entry->id,
        'farmer_id' => $second->id,
        'match_method' => 'NAME',
    ])->assertStatus(422);
});

it('releases a line without touching the farmer', function () {
    $entry = apiRosterLine('Lemson Ziwa', 'PDK119AW');
    $farmer = apiFarmer('Lemson Ziwa', 'PDK119AW');
    $actor = rosterActor('officer');

    actingAs($actor)->postJson('/api/v1/roster/bind', [
        'roster_entry_id' => $entry->id,
        'farmer_id' => $farmer->id,
        'match_method' => 'NATIONAL_ID',
    ])->assertOk();

    actingAs($actor)
        ->postJson("/api/v1/roster/{$entry->id}/unbind", ['reason' => 'Wrong person.'])
        ->assertOk()
        ->assertJsonPath('data.match_state', 'UNMATCHED')
        ->assertJsonPath('data.farmer_id', null);

    expect($farmer->fresh()->validation_status)->toBe('VALIDATED');
});

it('needs a real reason to set a line aside', function () {
    $entry = apiRosterLine('Ghost Person', 'ZZ999999');
    $actor = rosterActor('officer');

    actingAs($actor)
        ->postJson("/api/v1/roster/{$entry->id}/discard", ['reason' => 'no'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['reason']);

    actingAs($actor)
        ->postJson("/api/v1/roster/{$entry->id}/discard", ['reason' => 'Duplicate of MZS014-0004.'])
        ->assertOk()
        ->assertJsonPath('data.match_state', 'DISCARDED');
});

/* ─────────────────────────── browse ───────────────────────────────────── */

it('filters the roster down to the rows needing attention', function () {
    // A row with no resolved section needs attention too, so the clean row
    // has to actually resolve — otherwise this test passes for the wrong
    // reason, which is how it first failed.
    $farmer = apiFarmer('Anybody', 'ZZ000000');
    $section = Section::create([
        'epa_id' => $farmer->group->epa_id,
        'code' => 'SEC-KANY',
        'name' => 'Kanyika',
    ]);

    apiRosterLine('Clean Person', 'AA111111', [
        'district_id' => $farmer->group->district_id,
        'epa_id' => $farmer->group->epa_id,
        'section_id' => $section->id,
    ]);
    apiRosterLine('No Id', null);
    apiRosterLine('Short Id', 'TSBS757');

    $response = actingAs(rosterActor('mne'))
        ->getJson('/api/v1/roster?needs_attention=1');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);
});

it('searches the roster on the source values an operator can see', function () {
    apiRosterLine('Lemson Ziwa', 'PDK119AW');
    apiRosterLine('Grace Banda', 'AA111111');

    $response = actingAs(rosterActor('mne'))->getJson('/api/v1/roster?search=PDK119');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.name'))->toBe('Lemson Ziwa');
});

/* ─────────────────────────── permissions ──────────────────────────────── */

it('lets an officer match but not import', function () {
    $officer = rosterActor('officer');

    actingAs($officer)->getJson('/api/v1/roster')->assertOk();
    actingAs($officer)->getJson('/api/v1/imports')->assertForbidden();
});

it('lets M&E read the worklist and change nothing', function () {
    $entry = apiRosterLine('Lemson Ziwa', 'PDK119AW');
    $farmer = apiFarmer('Lemson Ziwa', 'PDK119AW');
    $mne = rosterActor('mne');

    actingAs($mne)->getJson('/api/v1/roster')->assertOk();
    actingAs($mne)->postJson('/api/v1/roster/bind', [
        'roster_entry_id' => $entry->id,
        'farmer_id' => $farmer->id,
        'match_method' => 'NATIONAL_ID',
    ])->assertForbidden();
});

it('keeps a dealer out of the roster entirely', function () {
    actingAs(rosterActor('dealer'))->getJson('/api/v1/roster')->assertForbidden();
});

/* ─────────────────────────── import over HTTP ─────────────────────────── */

it('imports PMU\'s template through the API as a dry run', function () {
    $file = new UploadedFile(
        base_path('tests/Fixtures/beneficiary_roster.xlsx'),
        'SAPP_II_Supported_EPAs.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true,
    );

    $response = actingAs(rosterActor('admin'))
        ->post('/api/v1/imports', [
            'file' => $file,
            'type' => ImportType::BeneficiaryRoster->value,
            'mode' => ImportMode::DryRun->value,
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.format_detected', 'beneficiary_roster');

    // QUEUE_CONNECTION=sync in the test env, so the job has already run.
    $batch = ImportBatch::query()->sole();

    expect($batch->status)->toBe(ImportStatus::Completed)
        ->and($batch->created_count)->toBe(18)
        ->and(RosterEntry::count())->toBe(0);

    actingAs(rosterActor('admin'))
        ->getJson("/api/v1/imports/{$batch->id}/errors?severity=warning")
        ->assertOk()
        ->assertJsonStructure(['data' => [['row_number', 'error_type', 'severity', 'message']]]);
});

it('refuses a file that is not a beneficiary list', function () {
    $path = base_path('tests/Fixtures/not-a-roster.csv');
    file_put_contents($path, "colour,size\nred,large\n");

    $response = actingAs(rosterActor('admin'))
        ->post('/api/v1/imports', [
            'file' => new UploadedFile($path, 'wrong.csv', 'text/csv', null, true),
            'type' => ImportType::BeneficiaryRoster->value,
            'mode' => ImportMode::DryRun->value,
        ]);

    $response->assertCreated();

    $batch = ImportBatch::query()->sole();

    expect($batch->status)->toBe(ImportStatus::Failed)
        ->and($batch->failure_message)->toContain('does not look like');

    @unlink($path);
});

it('starts every imported line unmatched, so nothing is entitled by import', function () {
    $file = new UploadedFile(
        base_path('tests/Fixtures/beneficiary_roster.xlsx'),
        'SAPP_II_Supported_EPAs.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true,
    );

    actingAs(rosterActor('admin'))->post('/api/v1/imports', [
        'file' => $file,
        'type' => ImportType::BeneficiaryRoster->value,
        'mode' => ImportMode::Commit->value,
    ])->assertCreated();

    expect(RosterEntry::count())->toBe(18)
        ->and(RosterEntry::where('match_state', RosterMatchState::UNMATCHED)->count())->toBe(18)
        ->and(RosterEntry::whereNotNull('farmer_id')->count())->toBe(0);
});

it('records the match method on the bound line', function () {
    $entry = apiRosterLine('Samuel Vincent Tembo', 'OKFAK4Q4');
    $farmer = apiFarmer('Samuel Tembo', 'OKFAK4Q4');

    actingAs(rosterActor('officer'))->postJson('/api/v1/roster/bind', [
        'roster_entry_id' => $entry->id,
        'farmer_id' => $farmer->id,
        'match_method' => RosterMatchMethod::NAME->value,
        'match_note' => 'Middle name missing on the card.',
    ])->assertOk()
        ->assertJsonPath('data.match_method', 'NAME')
        ->assertJsonPath('data.match_method_label', 'Name matched in the same FO');
});
