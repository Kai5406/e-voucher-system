<?php

use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\Group;
use App\Models\GroupVillageHead;
use App\Models\Region;
use App\Models\Section;
use App\Models\TraditionalAuthority;
use App\Models\Village;
use Database\Seeders\AdminUnitsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('admin units seeder loads the FISP scope (3 / 7 / 78 / 78 / 771 / 3,116 / 10,263 / 1,522)', function () {
    $this->seed(AdminUnitsSeeder::class);

    expect(Region::count())->toBe(3)
        ->and(District::count())->toBe(7)
        ->and(ExtensionPlanningArea::count())->toBe(78)
        ->and(TraditionalAuthority::count())->toBe(78)
        ->and(Section::count())->toBe(771)
        ->and(GroupVillageHead::count())->toBe(3116)
        ->and(Village::count())->toBe(10263)
        ->and(DB::table('section_village')->count())->toBe(1522);
});

test('district vote codes are correctly mapped (split districts share their parent vote)', function () {
    $this->seed(AdminUnitsSeeder::class);

    $byCode = District::query()->pluck('vote_code', 'code');

    expect($byCode->get('BLK'))->toBe('901')
        ->and($byCode->get('DAE'))->toBe('907')
        ->and($byCode->get('DAW'))->toBe('907')
        ->and($byCode->get('LLE'))->toBe('911')
        ->and($byCode->get('LLW'))->toBe('911')
        ->and($byCode->get('MZN'))->toBe('915')
        ->and($byCode->get('MZS'))->toBe('915');
});

test('every district has a region; every EPA, TA point to a district; every section, GVH chain up', function () {
    $this->seed(AdminUnitsSeeder::class);

    expect(District::query()->whereNull('region_id')->count())->toBe(0)
        ->and(ExtensionPlanningArea::query()->whereNull('district_id')->count())->toBe(0)
        ->and(TraditionalAuthority::query()->whereNull('district_id')->count())->toBe(0)
        ->and(Section::query()->whereNull('epa_id')->count())->toBe(0)
        ->and(GroupVillageHead::query()->whereNull('ta_id')->count())->toBe(0)
        ->and(Village::query()->whereNull('gvh_id')->count())->toBe(0);
});

test('seeder is idempotent (re-run keeps same row counts and IDs)', function () {
    $this->seed(AdminUnitsSeeder::class);
    $firstIds = Village::query()->orderBy('code')->limit(5)->pluck('id', 'code')->all();
    $firstCount = Village::count();

    $this->seed(AdminUnitsSeeder::class);
    $secondIds = Village::query()->orderBy('code')->limit(5)->pluck('id', 'code')->all();
    $secondCount = Village::count();

    expect($secondCount)->toBe($firstCount)
        ->and($secondIds)->toBe($firstIds);
});

test('Mzimba South canonical row wins over the source duplicate', function () {
    // FISP source has both `MZS` (canonical) and `mzs` (legacy duplicate).
    // The exporter filters to uppercase codes, so only the canonical lands.
    $this->seed(AdminUnitsSeeder::class);

    expect(District::query()->where('code', 'MZS')->count())->toBe(1)
        ->and(District::query()->where('code', 'mzs')->count())->toBe(0);
});

test('Lilongwe West has its FISP-sourced EPAs and TAs (~spot-check)', function () {
    $this->seed(AdminUnitsSeeder::class);

    $llw = District::query()->where('code', 'LLW')->first();
    expect($llw)->not->toBeNull();

    // LLW: 23 EPAs, 20 TAs (per the survey numbers in the port plan).
    expect($llw->extensionPlanningAreas()->count())->toBe(23)
        ->and($llw->traditionalAuthorities()->count())->toBe(20);
});

test('section ↔ village pivot keys both halves to surviving rows', function () {
    $this->seed(AdminUnitsSeeder::class);

    $orphanSections = DB::table('section_village as sv')
        ->leftJoin('sections as s', 's.id', '=', 'sv.section_id')
        ->whereNull('s.id')
        ->count();
    $orphanVillages = DB::table('section_village as sv')
        ->leftJoin('villages as v', 'v.id', '=', 'sv.village_id')
        ->whereNull('v.id')
        ->count();

    expect($orphanSections)->toBe(0)
        ->and($orphanVillages)->toBe(0);
});

test('a re-seed keeps every link to a place (it runs on every container start)', function () {
    // Until 2026-11-01 the seeder deleted the hierarchy and inserted it again.
    // The IDs came back the same, but every nullOnDelete link was nulled on
    // each deploy: the roster, the FO groups, farmers' sections, dealers.
    $this->seed(AdminUnitsSeeder::class);

    $section = Section::query()->with('extensionPlanningArea')->first();
    $epa = $section->extensionPlanningArea;
    $group = Group::create([
        'name' => 'Tigwirizane', 'group_code' => 'G-SEED', 'type' => 'VSL',
        'district_id' => $epa->district_id, 'epa_id' => $epa->id,
    ]);
    DB::table('beneficiary_roster')->insert([
        'id' => (string) Str::orderedUuid(),
        'source_file' => 'f.xlsx', 'source_sheet' => 's', 'source_row' => 1,
        'district_id' => $epa->district_id, 'epa_id' => $epa->id, 'section_id' => $section->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->seed(AdminUnitsSeeder::class);

    expect($group->fresh()->district_id)->toBe($epa->district_id)
        ->and($group->fresh()->epa_id)->toBe($epa->id)
        ->and(DB::table('beneficiary_roster')->value('section_id'))->toBe($section->id)
        ->and(Village::count())->toBe(10263);
});
