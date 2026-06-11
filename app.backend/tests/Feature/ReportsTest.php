<?php

use App\Models\AgroDealer;
use App\Models\Farmer;
use App\Models\Redemption;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Models\Voucher;
use App\Services\GroupService;
use App\Services\PackageService;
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

function reportActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function seedReportFixture(): array
{
    $season = Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);

    $lilongwe = testDistrict(); // LLW Lilongwe West
    $mzimba = testDistrict('MZN', 'Mzimba North', '915');

    $village = testVillage();
    $section = testSection();

    $groupA = (new GroupService)->create(array_merge([
        'name' => 'Lilongwe Club',
        'type' => 'CLUB',
        'district_id' => $lilongwe->id,
        'village_id' => $village->id,
        'section_id' => $section->id,
    ], testGroupLeaders()));

    $groupB = (new GroupService)->create(array_merge([
        'name' => 'Mzimba Coop',
        'type' => 'COOP',
        'district_id' => $mzimba->id,
        'village_id' => $village->id,
        'section_id' => $section->id,
    ], testGroupLeaders(), [
        // Unique IDs so the leaders don't collide with groupA (national_id is unique-ish
        // in real life, but our seeder helper uses fixed strings — bump them here).
        'chairperson_national_id' => 'BB12CD34',
        'secretary_national_id' => 'BB56GH78',
        'treasurer_national_id' => 'BB90KL12',
    ]));

    $farmer1 = Farmer::create([
        'farmer_code' => 'F-001', 'group_id' => $groupA->id, 'full_name' => 'F1',
        'national_id' => 'N1', 'phone' => '01', 'gender' => 'M', 'age' => 30,
        'household_size' => 4, 'validation_status' => 'VALIDATED',
    ]);
    $farmer2 = Farmer::create([
        'farmer_code' => 'F-002', 'group_id' => $groupA->id, 'full_name' => 'F2',
        'national_id' => 'N2', 'phone' => '02', 'gender' => 'F', 'age' => 35,
        'household_size' => 5, 'validation_status' => 'PENDING',
    ]);
    $farmer3 = Farmer::create([
        'farmer_code' => 'F-003', 'group_id' => $groupB->id, 'full_name' => 'F3',
        'national_id' => 'N3', 'phone' => '03', 'gender' => 'M', 'age' => 40,
        'household_size' => 6, 'validation_status' => 'REJECTED',
    ]);

    $fertilizerPkg = (new PackageService)->create([
        'season_id' => $season->id, 'name' => 'NPK', 'type' => 'FERTILIZER',
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
    ]);
    $seedsPkg = (new PackageService)->create([
        'season_id' => $season->id, 'name' => 'Hybrid Maize', 'type' => 'SEEDS',
        'items' => [['input_name' => 'Hybrid Maize', 'unit' => 'kg', 'quantity' => 5]],
    ]);

    $issued = Voucher::create([
        'voucher_code' => 'V-1', 'season_id' => $season->id, 'package_id' => $fertilizerPkg->id,
        'farmer_id' => $farmer1->id, 'group_id' => $groupA->id,
        'package_type' => 'FERTILIZER', 'status' => 'ISSUED',
    ]);
    $redeemed = Voucher::create([
        'voucher_code' => 'V-2', 'season_id' => $season->id, 'package_id' => $seedsPkg->id,
        'farmer_id' => $farmer1->id, 'group_id' => $groupA->id,
        'package_type' => 'SEEDS', 'status' => 'REDEEMED',
    ]);

    $dealer = AgroDealer::create([
        'shop_code' => 'AD-1', 'shop_name' => 'Shop A', 'owner_name' => 'O',
        'district_id' => $lilongwe->id,
        'village_id' => $village->id,
        'section_id' => $section->id,
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
    ]);

    Redemption::create([
        'voucher_id' => $redeemed->id,
        'agro_dealer_id' => $dealer->id,
        'channel' => 'WEB',
        'redeemed_at' => now(),
    ]);

    return compact('season', 'groupA', 'groupB', 'farmer1', 'farmer2', 'farmer3', 'issued', 'redeemed', 'dealer');
}

it('returns district reach with totals and rows', function () {
    seedReportFixture();

    $response = actingAs(reportActor('officer'), 'sanctum')
        ->getJson('/api/v1/reports/district-reach')
        ->assertOk();

    expect($response->json('data.totals.districts'))->toBe(2);
    expect($response->json('data.totals.farmers'))->toBe(3);
    expect($response->json('data.totals.issued'))->toBe(2);
    expect($response->json('data.totals.redeemed'))->toBe(1);
    expect($response->json('data.totals.redemption_rate'))->toBe(50);

    $rows = collect($response->json('data.rows'))->keyBy('district');
    expect($rows['Lilongwe West']['farmers'])->toBe(2);
    expect($rows['Mzimba North']['farmers'])->toBe(1);
});

it('returns voucher funnel stages with package breakdown', function () {
    seedReportFixture();

    $response = actingAs(reportActor('officer'), 'sanctum')
        ->getJson('/api/v1/reports/voucher-funnel')
        ->assertOk();

    $stages = collect($response->json('data.stages'))->keyBy('key');
    expect($stages['registered']['count'])->toBe(3);
    expect($stages['validated']['count'])->toBe(1);
    expect($stages['issued']['count'])->toBe(2);
    expect($stages['redeemed']['count'])->toBe(1);

    $byType = collect($response->json('data.by_package_type'))->keyBy('package_type');
    expect($byType['FERTILIZER']['issued'])->toBe(1);
    expect($byType['SEEDS']['redeemed'])->toBe(1);
});

it('filters voucher funnel by package type', function () {
    seedReportFixture();

    $response = actingAs(reportActor('officer'), 'sanctum')
        ->getJson('/api/v1/reports/voucher-funnel?package_type=SEEDS')
        ->assertOk();

    $stages = collect($response->json('data.stages'))->keyBy('key');
    expect($stages['issued']['count'])->toBe(1);
    expect($stages['redeemed']['count'])->toBe(1);
});

it('returns dealer scorecard ranked by redemptions', function () {
    seedReportFixture();

    $response = actingAs(reportActor('officer'), 'sanctum')
        ->getJson('/api/v1/reports/dealer-scorecard')
        ->assertOk();

    expect($response->json('data.totals.dealers'))->toBe(1);
    expect($response->json('data.totals.redemptions'))->toBe(1);
    expect($response->json('data.top.shop_name'))->toBe('Shop A');
});

it('returns validation pipeline per district', function () {
    seedReportFixture();

    $response = actingAs(reportActor('officer'), 'sanctum')
        ->getJson('/api/v1/reports/validation-pipeline')
        ->assertOk();

    $rows = collect($response->json('data.rows'))->keyBy('district');
    expect($rows['Lilongwe West']['validated'])->toBe(1);
    expect($rows['Lilongwe West']['pending'])->toBe(1);
    expect($rows['Mzimba North']['rejected'])->toBe(1);

    expect($response->json('data.totals.validated'))->toBe(1);
    expect($response->json('data.totals.pending'))->toBe(1);
    expect($response->json('data.totals.rejected'))->toBe(1);
});

it('forbids dealers from reading reports', function () {
    actingAs(reportActor('dealer'), 'sanctum')
        ->getJson('/api/v1/reports/district-reach')
        ->assertForbidden();
});

it('rejects unauthenticated access to reports', function () {
    getJson('/api/v1/reports/district-reach')->assertUnauthorized();
});
