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
use App\Models\RosterEntry;
use App\Models\Section;
use App\Services\Imports\ImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The fixture mirrors PMU's SAPP_II_Supported_EPAs.xlsx: a merged title row,
 * then headers, then rows carrying the real defects of the 2026-10-23 file.
 * It is generated, not hand-typed — see the roster import notes.
 */
const FIXTURE = 'tests/Fixtures/beneficiary_roster.xlsx';

beforeEach(function () {
    // Just enough reference data for the fixture's rows to resolve. Note the
    // spellings: the file says "Katungubiri" and ours says "Katunguwiri",
    // which is the alias map's job, and "MALINGOWE" style upper case, which
    // is the normaliser's.
    $region = Region::create(['code' => 'REG-N', 'name' => 'North']);
    $south = Region::create(['code' => 'REG-S', 'name' => 'South']);

    $mzs = District::create(['region_id' => $region->id, 'code' => 'MZS', 'vote_code' => '915', 'name' => 'Mzimba South']);
    $blk = District::create(['region_id' => $south->id, 'code' => 'BLK', 'vote_code' => '901', 'name' => 'Balaka']);

    $epas = [
        'Emfeni' => ['Kanyika', 'Njewe'],
        'Mbawa' => ['Katunguwiri'],
        'Vibangalala' => ['Dimi'],
    ];

    foreach ($epas as $epaName => $sections) {
        $epa = ExtensionPlanningArea::create([
            'district_id' => $mzs->id,
            'code' => 'EPA-'.strtoupper(substr($epaName, 0, 4)),
            'name' => $epaName,
        ]);

        foreach ($sections as $sectionName) {
            Section::create([
                'epa_id' => $epa->id,
                'code' => 'SEC-'.strtoupper(substr($sectionName, 0, 6)),
                'name' => $sectionName,
            ]);
        }
    }

    $bazale = ExtensionPlanningArea::create(['district_id' => $blk->id, 'code' => 'EPA-BAZA', 'name' => 'Bazale']);
    Section::create(['epa_id' => $bazale->id, 'code' => 'SEC-JAMES', 'name' => 'James']);
});

/** Register and run the fixture, returning the finished batch. */
function runRoster(ImportMode $mode = ImportMode::Commit): ImportBatch
{
    $service = app(ImportService::class);
    $batch = $service->register(base_path(FIXTURE), ImportType::BeneficiaryRoster, $mode);

    return $service->run($batch);
}

/**
 * A farmer as field enrolment would leave one: in a group, with a scanned
 * national ID. Only used by the re-import test, which needs something real
 * to bind a roster row to.
 */
function enrolledFarmer(): Farmer
{
    $district = District::where('code', 'MZS')->sole();

    // firstOrCreate: since 2026-10-31 a committed list makes this FO's group
    // itself (FoGroupService), and the farmer joins that one.
    $group = Group::firstOrCreate(['group_code' => 'MZS014'], [
        'name' => 'Chipalato',
        'type' => 'CLUB',
        'district_id' => $district->id,
        'epa_id' => ExtensionPlanningArea::where('name', 'Emfeni')->sole()->id,
        'status' => 'ACTIVE',
        'max_members' => 30,
    ]);

    return Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'FARM-0001',
        'full_name' => 'Lemson Ziwa',
        'national_id' => 'PDK119AW',
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 41,
        'household_size' => 4,
        'validation_status' => 'VALIDATED',
    ]);
}

it('recognises PMU\'s template despite the merged title row above the headers', function () {
    $batch = app(ImportService::class)->register(base_path(FIXTURE), ImportType::BeneficiaryRoster, ImportMode::DryRun);

    expect($batch->format_detected)->toBe('beneficiary_roster');
});

it('imports every sheet and every row that names a person', function () {
    $batch = runRoster();

    expect($batch->status)->toBe(ImportStatus::Completed);

    // 16 Mzimba rows + 3 Balaka rows, less the one with neither a name nor
    // an ID, which is spreadsheet residue rather than a beneficiary.
    expect(RosterEntry::count())->toBe(18);
    expect(RosterEntry::where('source_sheet', 'Balaka')->count())->toBe(3);
});

it('never refuses a row for bad data — every complaint is a warning', function () {
    $batch = runRoster();

    expect($batch->error_count)->toBe(0)
        ->and($batch->warning_count)->toBeGreaterThan(0)
        ->and($batch->skipped_count)->toBe(0);
});

it('keeps a bad national ID exactly as typed and flags the shape', function () {
    runRoster();

    // Seven characters. Not padded, not truncated — padding would invent an
    // identity that belongs to somebody else.
    $short = RosterEntry::where('source_name', 'Sella Ngwira')->sole();
    expect($short->source_national_id)->toBe('TSBS757')
        ->and($short->search_national_id)->toBe('TSBS757')
        ->and($short->national_id_well_formed)->toBeFalse();

    // "MISSING" is a field worker saying they have none, not an identifier.
    $missing = RosterEntry::where('source_name', 'Malita Chisi')->sole();
    expect($missing->source_national_id)->toBe('MISSING')
        ->and($missing->search_national_id)->toBeNull()
        ->and($missing->national_id_well_formed)->toBeFalse();

    // Lower case is the same person, so it is upper-cased for searching.
    $lower = RosterEntry::where('source_name', 'Estery Mkandawire')->sole();
    expect($lower->source_national_id)->toBe('rr02cap0')
        ->and($lower->search_national_id)->toBe('RR02CAP0')
        ->and($lower->national_id_well_formed)->toBeTrue();
});

it('normalises a name for searching without touching the original', function () {
    runRoster();

    $entry = RosterEntry::where('search_national_id', 'OKFAK4Q4')->sole();

    expect($entry->source_name)->toBe('Samuel  Vincent-Tembo')
        ->and($entry->search_name)->toBe('SAMUEL VINCENT TEMBO');
});

it('stores an unusable gender as unknown rather than guessing', function () {
    runRoster();

    $entry = RosterEntry::where('source_name', 'Mwawi Ngoma')->sole();

    expect($entry->source_gender)->toBe('NaN')
        ->and($entry->gender)->toBeNull();
});

it('resolves a section whose spelling differs from the register', function () {
    runRoster();

    // Alias map: the file's "Katungubiri" is our "Katunguwiri".
    $alias = RosterEntry::where('source_section', 'Katungubiri')->sole();
    expect($alias->section_id)->not->toBeNull()
        ->and($alias->section->name)->toBe('Katunguwiri');

    // Normaliser: a trailing "Section" is noise.
    $trailing = RosterEntry::where('source_section', 'Njewe Section')->sole();
    expect($trailing->section->name)->toBe('Njewe');
});

it('imports a row whose place does not resolve, and says so', function () {
    $batch = runRoster();

    $ghost = RosterEntry::where('source_section', 'Nowhere At All')->sole();
    expect($ghost->section_id)->toBeNull()
        ->and($ghost->epa_id)->not->toBeNull()
        ->and($ghost->isPlaced())->toBeFalse();

    $atlantis = RosterEntry::where('source_district', 'Atlantis')->sole();
    expect($atlantis->district_id)->toBeNull()
        ->and($atlantis->epa_id)->toBeNull();

    expect($batch->errors()->where('error_type', 'UNKNOWN_SECTION')->count())->toBe(1)
        ->and($batch->errors()->where('error_type', 'UNKNOWN_DISTRICT')->count())->toBe(1);
});

it('survives a person\'s name typed into the ADD column', function () {
    runRoster();

    $entry = RosterEntry::where('source_name', 'Tionge Chirwa')->sole();

    expect($entry->source_add)->toBe('Idah Moyo')
        ->and($entry->section->name)->toBe('Dimi');
});

it('reports a repeated national ID without resolving it', function () {
    $batch = runRoster();

    // Both rows survive. Which of the two owns the ID is a question for the
    // FO and the scanned cards, not for an importer.
    expect(RosterEntry::where('search_national_id', 'PDK119AW')->count())->toBe(2);

    expect($batch->errors()->where('error_type', 'DUPLICATE_IN_FILE')->count())->toBeGreaterThanOrEqual(2);
});

it('reports a serial shared by two beneficiaries', function () {
    $batch = runRoster();

    expect(RosterEntry::where('source_serial', 'MZS014-0001')->count())->toBe(2);

    $warning = $batch->errors()
        ->where('error_type', 'DUPLICATE_IN_FILE')
        ->where('key_value', 'MZS014-0001')
        ->first();

    expect($warning)->not->toBeNull()
        ->and($warning->message)->toContain('renumbered');
});

it('starts every row unmatched and bound to nobody', function () {
    runRoster();

    expect(RosterEntry::where('match_state', RosterMatchState::UNMATCHED)->count())->toBe(18)
        ->and(RosterEntry::whereNotNull('farmer_id')->count())->toBe(0);
});

it('writes nothing on a dry run but counts what a commit would do', function () {
    $batch = runRoster(ImportMode::DryRun);

    expect($batch->status)->toBe(ImportStatus::Completed)
        ->and(RosterEntry::count())->toBe(0)
        ->and($batch->created_count)->toBe(18)
        ->and($batch->summary['dry_run'])->toBeTrue();
});

it('updates rather than doubles when the same file is imported twice', function () {
    runRoster();
    $first = RosterEntry::where('search_national_id', 'PDK119AW')->orderBy('source_row')->first();

    runRoster();

    expect(RosterEntry::count())->toBe(18);
    expect(RosterEntry::where('search_national_id', 'PDK119AW')->orderBy('source_row')->first()->id)
        ->toBe($first->id);
});

it('leaves an existing match alone when the file is re-imported', function () {
    runRoster();

    $entry = RosterEntry::where('search_national_id', 'PDK119AW')->orderBy('source_row')->first();
    $farmer = enrolledFarmer();
    $entry->forceFill([
        'farmer_id' => $farmer->id,
        'match_state' => RosterMatchState::MATCHED,
        'match_method' => RosterMatchMethod::NATIONAL_ID,
        'matched_at' => now(),
    ])->save();

    runRoster();

    $entry->refresh();

    // A re-import must never un-match somebody already enrolled.
    expect($entry->farmer_id)->toBe($farmer->id)
        ->and($entry->match_state)->toBe(RosterMatchState::MATCHED);
});

it('tallies the data-cleaning worklist in the batch summary', function () {
    $batch = runRoster();

    $roster = $batch->summary['per_level']['roster'];

    expect($roster['missing_national_id'])->toBe(2)   // blank + "MISSING"
        ->and($roster['malformed_national_id'])->toBe(1)
        ->and($roster['blank_name'])->toBe(1)
        ->and($roster['unresolved_section'])->toBe(1)
        ->and($roster['unresolved_district'])->toBe(1)
        ->and($roster['farmer_organisations'])->toBe(6)
        ->and($roster['sheets'])->toBe(2);
});

it('makes the FO groups when a list is committed, and none on a dry run', function () {
    runRoster(ImportMode::DryRun);
    expect(Group::query()->count())->toBe(0);

    $batch = runRoster(ImportMode::Commit);

    $fos = RosterEntry::query()->whereNotNull('source_fo_code')->distinct()->count('source_fo_code');
    expect($fos)->toBeGreaterThan(0)
        ->and(Group::query()->whereIn('group_code', RosterEntry::query()->pluck('source_fo_code'))->count())->toBe($fos)
        ->and($batch->summary['per_level']['fo_groups']['created'])->toBe($fos);
});

it('puts back place links that were lost, on the list and on the FO groups', function () {
    // The old re-seed nulled every link to a place on each deploy. The names
    // stay in the source_* columns, so the links can be rebuilt from them.
    runRoster();
    $placed = RosterEntry::query()->whereNotNull('district_id')->count();
    $before = RosterEntry::where('source_section', 'Katungubiri')->sole();

    RosterEntry::query()->update(['district_id' => null, 'epa_id' => null, 'section_id' => null]);
    Group::query()->update(['district_id' => null, 'epa_id' => null]);

    $this->artisan('roster:relink-places')->assertSuccessful();

    $after = RosterEntry::where('source_section', 'Katungubiri')->sole();
    expect(RosterEntry::query()->whereNotNull('district_id')->count())->toBe($placed)
        ->and($after->section_id)->toBe($before->section_id)
        ->and(RosterEntry::where('source_district', 'Atlantis')->sole()->district_id)->toBeNull()
        ->and(Group::query()->where('group_code', $after->source_fo_code)->sole()->epa_id)->toBe($after->epa_id);
});
