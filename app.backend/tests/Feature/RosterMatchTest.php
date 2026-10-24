<?php

use App\Enums\RosterMatchMethod;
use App\Enums\RosterMatchState;
use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Region;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\User;
use App\Services\PermissionsService;
use App\Services\RosterMatchService;
use App\Support\PermissionsCatalog;
use App\Support\Roster\RosterNormaliser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

/**
 * A roster line as the importer would have left it: source columns verbatim,
 * normalised copies alongside, bound to nobody.
 *
 * @param  array<string, mixed>  $overrides
 */
function rosterLine(string $name, ?string $nid, array $overrides = []): RosterEntry
{
    static $row = 2;

    return RosterEntry::create(array_merge([
        'source_file' => 'SAPP_II.xlsx',
        'source_sheet' => 'Mzimba South',
        'source_row' => $row++,
        'source_fo_code' => 'MZS014',
        'source_fo_name' => 'Chipalato',
        'source_serial' => 'MZS014-'.str_pad((string) $row, 4, '0', STR_PAD_LEFT),
        'source_name' => $name,
        'source_national_id' => $nid,
        'search_name' => RosterNormaliser::name($name),
        'search_national_id' => RosterNormaliser::nationalId($nid),
        'national_id_well_formed' => RosterNormaliser::nationalIdWellFormed(
            RosterNormaliser::nationalId($nid)
        ),
        'gender' => 'M',
    ], $overrides));
}

function enrolled(string $name, string $nid, string $gender = 'M'): Farmer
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
        [
            'name' => 'Chipalato', 'type' => 'CLUB', 'district_id' => $district->id,
            'epa_id' => $epa->id, 'status' => 'ACTIVE', 'max_members' => 60,
        ]
    );

    return Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'FARM-'.str_pad((string) $code++, 4, '0', STR_PAD_LEFT),
        'full_name' => $name,
        'national_id' => $nid,
        'phone' => '0888000'.str_pad((string) $code, 3, '0', STR_PAD_LEFT),
        'gender' => $gender,
        'age' => 40,
        'household_size' => 4,
        'validation_status' => 'VALIDATED',
    ]);
}

function matcher(): RosterMatchService
{
    return app(RosterMatchService::class);
}

it('puts an exact national ID match first', function () {
    rosterLine('Someone Else', 'AA111111');
    $target = rosterLine('Lemson Ziwa', 'PDK119AW');

    $top = matcher()->suggest('Lemson Ziwa', 'PDK119AW', 'MZS014')->first();

    expect($top['entry']->id)->toBe($target->id)
        ->and($top['reasons'])->toContain('National ID matches exactly');
});

it('finds the person when the national ID on the list is wrong', function () {
    // The real case: 4.7% of PMU's IDs are not even 8 characters, so the
    // scanned card will not equal the list. The name has to carry it.
    $target = rosterLine('Sella Ngwira', 'TSBS757');

    $top = matcher()->suggest('Sella Ngwira', 'H6AEQT1G', 'MZS014')->first();

    expect($top['entry']->id)->toBe($target->id)
        ->and($top['reasons'])->toContain('Name matches exactly');
});

it('finds the person when the list has no national ID at all', function () {
    $target = rosterLine('Isaac Banda', null);

    $top = matcher()->suggest('Isaac Banda', 'R5J6RYJ8', 'MZS014')->first();

    expect($top['entry']->id)->toBe($target->id);
});

it('matches across a missing or extra middle name', function () {
    $target = rosterLine('Samuel Vincent Tembo', 'OKFAK4Q4');

    $top = matcher()->suggest('Samuel Tembo', null, 'MZS014')->first();

    expect($top['entry']->id)->toBe($target->id)
        ->and($top['reasons'])->toContain('Every name part matches, one has an extra name');
});

it('offers a shortlist when a name repeats inside the FO', function () {
    // 165 rows in PMU's first file share a name with another row in the same
    // FO. The system must not pick one; it must show both.
    rosterLine('Grace Banda', 'AA111111');
    rosterLine('Grace Banda', 'BB222222');

    $suggestions = matcher()->suggest('Grace Banda', null, 'MZS014');

    expect($suggestions)->toHaveCount(2)
        ->and($suggestions[0]['score'])->toBe($suggestions[1]['score']);
});

it('ranks a disagreeing gender lower without hiding it', function () {
    $female = rosterLine('Chimwemwe Phiri', null, ['gender' => 'F']);
    $male = rosterLine('Chimwemwe Phiri', null, ['gender' => 'M']);

    $suggestions = matcher()->suggest('Chimwemwe Phiri', null, 'MZS014', 'F');

    expect($suggestions)->toHaveCount(2)
        ->and($suggestions[0]['entry']->id)->toBe($female->id)
        ->and($suggestions[1]['entry']->id)->toBe($male->id)
        ->and($suggestions[1]['reasons'])->toContain('Gender on the list disagrees');
});

it('keeps the shortlist inside the enumerator\'s FO', function () {
    rosterLine('Grace Banda', 'AA111111', ['source_fo_code' => 'MZS014']);
    rosterLine('Grace Banda', 'BB222222', ['source_fo_code' => 'BLK001']);

    $suggestions = matcher()->suggest('Grace Banda', null, 'MZS014');

    expect($suggestions)->toHaveCount(1)
        ->and($suggestions[0]['entry']->source_fo_code)->toBe('MZS014');
});

it('still surfaces an exact ID match sitting in another FO', function () {
    // Somebody moved, or the FO on the list is wrong. Worth showing.
    $elsewhere = rosterLine('Lemson Ziwa', 'PDK119AW', ['source_fo_code' => 'BLK001']);

    $suggestions = matcher()->suggest('Lemson Ziwa', 'PDK119AW', 'MZS014');

    expect($suggestions->pluck('entry.id'))->toContain($elsewhere->id);
});

it('searches an FO with nothing unmatched left in it', function () {
    // The state every finished FO ends up in, and it used to throw a SQL
    // error rather than return nothing. The cross-FO lookup below passed the
    // literal string 'none' as a stand-in exclusion key when there was
    // nothing to exclude, and Postgres refused to cast it to a uuid — so an
    // officer scanning an ID card into a completed FO got a database error
    // instead of "nobody to match".
    $taken = rosterLine('Lemson Ziwa', 'PDK119AW');
    matcher()->bind($taken, enrolled('Lemson Ziwa', 'PDK119AW'), RosterMatchMethod::NATIONAL_ID);

    expect(matcher()->suggest('Grace Banda', 'WTNYDWC4', 'MZS014'))->toHaveCount(0);
});

it('searches an FO that has no roster lines at all', function () {
    // A group created in the app before PMU's list reaches that FO.
    expect(matcher()->suggest('Grace Banda', 'WTNYDWC4', 'BLK999'))->toHaveCount(0);
});

it('never puts a made-up key in a roster query', function () {
    // The assertion the two tests above cannot make. They run on SQLite,
    // which has no uuid type and happily compares a uuid column to the
    // string 'none'; only Postgres refuses, so on this suite those tests
    // would pass with the defect still in place. This one looks at the
    // bindings instead and fails on any driver.
    //
    // No roster line is seeded, on purpose. The made-up key only appeared
    // once the FO search came back empty, so a test that seeds a matchable
    // row never reaches the broken branch — which is exactly the mistake the
    // first version of this test made, and it passed against the defect.

    DB::enableQueryLog();
    matcher()->suggest('Grace Banda', 'WTNYDWC4', 'MZS014');
    $bindings = collect(DB::getQueryLog())->flatMap(fn ($q) => $q['bindings']);
    DB::disableQueryLog();

    expect($bindings)->not->toContain('none');
});

it('never suggests a line already bound to somebody', function () {
    $taken = rosterLine('Lemson Ziwa', 'PDK119AW');
    matcher()->bind($taken, enrolled('Lemson Ziwa', 'PDK119AW'), RosterMatchMethod::NATIONAL_ID);

    expect(matcher()->suggest('Lemson Ziwa', 'PDK119AW', 'MZS014'))->toHaveCount(0);
});

it('returns nothing when given nothing to go on', function () {
    rosterLine('Lemson Ziwa', 'PDK119AW');

    expect(matcher()->suggest(null, null, 'MZS014'))->toHaveCount(0);
});

it('records who bound a line and how', function () {
    $entry = rosterLine('Lemson Ziwa', 'PDK119AW');
    $farmer = enrolled('Lemson Ziwa', 'PDK119AW');
    $actor = User::factory()->create();

    $bound = matcher()->bind($entry, $farmer, RosterMatchMethod::NATIONAL_ID, $actor);

    expect($bound->match_state)->toBe(RosterMatchState::MATCHED)
        ->and($bound->farmer_id)->toBe($farmer->id)
        ->and($bound->match_method)->toBe(RosterMatchMethod::NATIONAL_ID)
        ->and($bound->matched_by_id)->toBe($actor->id)
        ->and($bound->matched_at)->not->toBeNull();
});

it('demands a note for a manual match', function () {
    $entry = rosterLine('Lemsen Ziwah', 'XXXXXXXX');
    $farmer = enrolled('Lemson Ziwa', 'PDK119AW');

    expect(fn () => matcher()->bind($entry, $farmer, RosterMatchMethod::MANUAL))
        ->toThrow(ValidationException::class);

    $bound = matcher()->bind($entry, $farmer, RosterMatchMethod::MANUAL, null, 'FO chairperson confirmed, ID card spells it differently.');

    expect($bound->match_note)->toContain('chairperson');
});

it('refuses to bind two farmers to one line', function () {
    $entry = rosterLine('Grace Banda', 'AA111111');
    matcher()->bind($entry, enrolled('Grace Banda', 'AA111111'), RosterMatchMethod::NATIONAL_ID);

    expect(fn () => matcher()->bind($entry->refresh(), enrolled('Grace Banda', 'CC333333'), RosterMatchMethod::NAME))
        ->toThrow(ValidationException::class);
});

it('refuses to bind one farmer to two lines', function () {
    $farmer = enrolled('Grace Banda', 'AA111111');
    matcher()->bind(rosterLine('Grace Banda', 'AA111111'), $farmer, RosterMatchMethod::NATIONAL_ID);

    expect(fn () => matcher()->bind(rosterLine('Grace Banda', 'BB222222'), $farmer, RosterMatchMethod::NAME))
        ->toThrow(ValidationException::class);
});

it('releases a line without touching the farmer', function () {
    $entry = rosterLine('Lemson Ziwa', 'PDK119AW');
    $farmer = enrolled('Lemson Ziwa', 'PDK119AW');
    matcher()->bind($entry, $farmer, RosterMatchMethod::NATIONAL_ID);

    $released = matcher()->unbind($entry->refresh(), null, 'Wrong person.');

    expect($released->farmer_id)->toBeNull()
        ->and($released->match_state)->toBe(RosterMatchState::UNMATCHED)
        ->and($farmer->fresh())->not->toBeNull()
        ->and($farmer->fresh()->validation_status)->toBe('VALIDATED');
});

it('sets a line aside only with a reason, and only if unbound', function () {
    $entry = rosterLine('Ghost Person', 'ZZ999999');

    expect(fn () => matcher()->discard($entry, '  '))->toThrow(ValidationException::class);

    $discarded = matcher()->discard($entry, 'Duplicate of MZS014-0004; same person listed twice.');
    expect($discarded->match_state)->toBe(RosterMatchState::DISCARDED);

    $bound = rosterLine('Lemson Ziwa', 'PDK119AW');
    matcher()->bind($bound, enrolled('Lemson Ziwa', 'PDK119AW'), RosterMatchMethod::NATIONAL_ID);

    expect(fn () => matcher()->discard($bound->refresh(), 'Changed my mind.'))
        ->toThrow(ValidationException::class);
});

it('reports progress, including how much of the rest is hard', function () {
    rosterLine('Lemson Ziwa', 'PDK119AW');
    rosterLine('No Id Here', null);
    rosterLine('Also No Id', 'MISSING');
    $bound = rosterLine('Grace Banda', 'AA111111');
    matcher()->bind($bound, enrolled('Grace Banda', 'AA111111'), RosterMatchMethod::NATIONAL_ID);

    $progress = matcher()->progress('MZS014');

    expect($progress['total'])->toBe(4)
        ->and($progress['matched'])->toBe(1)
        ->and($progress['unmatched'])->toBe(3)
        ->and($progress['no_usable_national_id'])->toBe(2);
});
