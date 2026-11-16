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
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

/**
 * The verification dashboard (2026-11-16): coverage of PMU's list and the
 * quality of what was verified, per district.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function vpFarmer(string $nid): Farmer
{
    static $n = 0;
    $n++;
    $group = (new GroupService)->create(array_merge(testLocation(), ['name' => 'Progress Club '.$n, 'type' => 'CLUB']));

    return (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'Progress Person '.$n,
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
function vpLine(array $overrides = []): RosterEntry
{
    static $row = 2;
    $location = testLocation();
    $entry = (new RosterEntry)->forceFill(array_merge([
        'source_file' => 'list.xlsx',
        'source_sheet' => 'Balaka',
        'source_row' => $row++,
        'source_fo_code' => 'BLK007',
        'source_name' => 'Someone',
        'national_id_well_formed' => true,
        'district_id' => $location['district_id'],
        'epa_id' => $location['epa_id'],
    ], $overrides));
    $entry->save();

    return $entry;
}

it('counts coverage of the list and the state of the people verified, per district', function () {
    $matched = vpFarmer('AA000001');
    vpLine(['farmer_id' => $matched->id, 'match_state' => RosterMatchState::MATCHED, 'match_method' => RosterMatchMethod::NATIONAL_ID, 'matched_at' => now()]);
    vpLine();
    vpLine();
    vpLine(['match_state' => RosterMatchState::DISCARDED]);

    vpFarmer('AA000002'); // still to check
    vpFarmer('AA000003')->forceFill(['roster_checked_at' => now()])->save(); // not on the list

    $data = actingAs(User::factory()->create()->assignRole('officer'))
        ->getJson('/api/v1/stats/verification')
        ->assertOk()
        ->json('data');

    $district = collect($data['districts'])->firstWhere('district_id', testLocation()['district_id']);

    expect($district['list_lines'])->toBe(3) // the excluded line does not count
        ->and($district['list_found'])->toBe(1)
        ->and($district['coverage'])->toBe(33)
        ->and($district['verified'])->toBe(3)
        ->and($district['on_list'])->toBe(1)
        ->and($district['to_check'])->toBe(1)
        ->and($district['not_on_list'])->toBe(1)
        ->and($district['fingers_none'])->toBe(3)
        ->and($district['no_photo'])->toBe(3)
        ->and($district['today'])->toBe(3)
        ->and($data['totals']['verified'])->toBe(3)
        ->and($data['daily'])->toHaveCount(14)
        ->and(end($data['daily'])['count'])->toBe(3);
});

it('is behind the dashboards grant', function () {
    $role = Role::create(['name' => 'no-dashboards', 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->assignRole($role);

    actingAs($user)->getJson('/api/v1/stats/verification')->assertForbidden();
});
