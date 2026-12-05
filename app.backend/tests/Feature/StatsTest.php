<?php

use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Models\Voucher;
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

function statsActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('stats index returns programme-wide rollups', function () {
    actingAs(statsActor('admin'))
        ->getJson('/api/v1/stats')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'registered_farmers',
                'total_groups',
                'vouchers_issued',
                'vouchers_redeemed',
                'redemption_rate',
            ],
        ]);
});

it('breakdowns endpoint resolves district names through the reference FK', function () {
    $lilongwe = testDistrict(); // LLW Lilongwe West
    $balaka = testDistrict('BLK', 'Balaka', '901');

    Group::create([
        'group_code' => 'GR-LLW1',
        'name' => 'LLW Club',
        'type' => 'CLUB',
        'district_id' => $lilongwe->id,
        'status' => 'ACTIVE',
        'max_members' => 25,
    ]);

    Group::create([
        'group_code' => 'GR-BLK1',
        'name' => 'BLK Coop',
        'type' => 'COOP',
        'district_id' => $balaka->id,
        'status' => 'ACTIVE',
        'max_members' => 25,
    ]);

    // One group without a resolved district (legacy / unrecognised backfill).
    Group::create([
        'group_code' => 'GR-NULL',
        'name' => 'Orphan',
        'type' => 'CLUB',
        'district_id' => null,
        'status' => 'ACTIVE',
        'max_members' => 25,
    ]);

    // Farmer rows so validation_status + allocation_status keys are populated.
    $llGroup = Group::where('group_code', 'GR-LLW1')->first();
    Farmer::create([
        'group_id' => $llGroup->id, 'farmer_code' => 'F1', 'full_name' => 'F1',
        'national_id' => 'N1', 'phone' => '01', 'gender' => 'M', 'age' => 30,
        'household_size' => 4, 'validation_status' => 'VALIDATED',
    ]);

    $response = actingAs(statsActor('admin'))
        ->getJson('/api/v1/stats/breakdowns')
        ->assertOk();

    $rows = collect($response->json('data.groups_by_district'))->keyBy('district');
    expect($rows)->toHaveKeys(['Lilongwe West', 'Balaka', 'Unknown']);
    expect($rows['Lilongwe West']['count'])->toBe(1);
    expect($rows['Balaka']['count'])->toBe(1);
    expect($rows['Unknown']['count'])->toBe(1);
});

it('counts farmers, and the people who have collected, by gender', function () {
    $group = Group::create(array_merge(testLocation(), [
        'group_code' => 'GR-GEN', 'name' => 'Gender Club', 'type' => 'CLUB', 'status' => 'ACTIVE', 'max_members' => 25,
    ]));
    $farmer = fn (string $code, string $gender) => Farmer::create([
        'group_id' => $group->id, 'farmer_code' => $code, 'full_name' => $code, 'national_id' => 'N'.$code,
        'phone' => '0888'.$code, 'gender' => $gender, 'age' => 30, 'household_size' => 4,
    ]);
    $grace = $farmer('1', 'F');
    $mercy = $farmer('2', 'F');
    $john = $farmer('3', 'M');

    $season = Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);
    $package = Package::create(['season_id' => $season->id, 'name' => 'Maize', 'type' => 'COMBO', 'is_active' => true]);
    $lastSeason = Season::create(['name' => '2024/25', 'year' => 2024, 'is_active' => false]);
    $voucher = fn (Farmer $f, string $code, string $status, ?Season $in = null) => Voucher::create([
        'voucher_code' => $code, 'season_id' => ($in ?? $season)->id, 'package_id' => $package->id, 'package_type' => 'COMBO',
        'farmer_id' => $f->id, 'group_id' => $group->id, 'status' => $status, 'issued_at' => now(),
    ]);
    // Grace collected in two seasons: she is one person.
    $voucher($grace, 'V1', 'REDEEMED', $lastSeason);
    $voucher($grace, 'V2', 'PARTIALLY_REDEEMED');
    $voucher($mercy, 'V3', 'ISSUED');
    $voucher($john, 'V4', 'REDEEMED');

    actingAs(statsActor('admin'))
        ->getJson('/api/v1/stats/breakdowns')
        ->assertOk()
        ->assertJsonPath('data.farmers_by_gender', ['F' => 2, 'M' => 1])
        ->assertJsonPath('data.redeemed_by_gender', ['F' => 1, 'M' => 1]);
});
