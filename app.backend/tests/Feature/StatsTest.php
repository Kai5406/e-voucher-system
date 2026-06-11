<?php

use App\Models\Farmer;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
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

    Group::create(array_merge([
        'group_code' => 'GR-LLW1',
        'name' => 'LLW Club',
        'type' => 'CLUB',
        'district_id' => $lilongwe->id,
        'epa' => 'A',
        'status' => 'ACTIVE',
        'max_members' => 25,
    ], testGroupLeaders()));

    Group::create(array_merge([
        'group_code' => 'GR-BLK1',
        'name' => 'BLK Coop',
        'type' => 'COOP',
        'district_id' => $balaka->id,
        'epa' => 'B',
        'status' => 'ACTIVE',
        'max_members' => 25,
    ], testGroupLeaders(), [
        // Bump chairperson ID so the second group's bearers don't collide.
        'chairperson_national_id' => 'BB12CD34',
        'secretary_national_id' => 'BB56GH78',
        'treasurer_national_id' => 'BB90KL12',
    ]));

    // One group without a resolved district (legacy / unrecognised backfill).
    Group::create(array_merge([
        'group_code' => 'GR-NULL',
        'name' => 'Orphan',
        'type' => 'CLUB',
        'district_id' => null,
        'epa' => 'C',
        'status' => 'ACTIVE',
        'max_members' => 25,
    ], testGroupLeaders(), [
        'chairperson_national_id' => 'CC12CD34',
        'secretary_national_id' => 'CC56GH78',
        'treasurer_national_id' => 'CC90KL12',
    ]));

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
