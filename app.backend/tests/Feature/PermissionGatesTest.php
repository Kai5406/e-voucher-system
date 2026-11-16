<?php

use App\Models\Farmer;
use App\Models\Role;
use App\Models\User;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

/**
 * Create, delete and export each have their own grant (2026-11-16). Before,
 * they rode on view/update: the role matrix offered "Delete farmers" and it
 * did nothing, and a field enumerator who could read the list could
 * download every beneficiary's name, ID and phone.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

/**
 * A user holding exactly these permissions, through a role of their own, the
 * way the live "Enumerator" role is built on the console.
 *
 * @param  list<string>  $permissions
 */
function pgUser(array $permissions): User
{
    static $n = 0;
    $role = Role::create(['name' => 'custom-'.++$n, 'guard_name' => 'web']);
    $role->syncPermissions($permissions);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function pgFarmer(): Farmer
{
    static $n = 0;
    $n++;
    $group = (new GroupService)->create(array_merge(testLocation(), ['name' => 'Gates Club '.$n, 'type' => 'CLUB']));

    return (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'Gate Person '.$n,
        'national_id' => 'PG'.str_pad((string) $n, 6, '0', STR_PAD_LEFT),
        'phone' => '0888123456',
        'gender' => 'F',
        'age' => 40,
        'household_size' => 1,
    ]);
}

it('does not let "update farmers" delete a farmer', function () {
    $farmer = pgFarmer();

    actingAs(pgUser(['farmers.view', 'farmers.update']))
        ->deleteJson("/api/v1/farmers/{$farmer->id}")
        ->assertForbidden();

    actingAs(pgUser(['farmers.view', 'farmers.update']))
        ->postJson('/api/v1/farmers/bulk/delete', ['farmer_ids' => [$farmer->id]])
        ->assertForbidden();

    expect(Farmer::query()->whereKey($farmer->id)->exists())->toBeTrue();
});

it('lets "delete farmers" delete one', function () {
    $farmer = pgFarmer();

    actingAs(pgUser(['farmers.view', 'farmers.delete']))
        ->deleteJson("/api/v1/farmers/{$farmer->id}")
        ->assertNoContent();
});

it('needs "create farmers" to add one, not "update farmers"', function () {
    actingAs(pgUser(['farmers.view', 'farmers.update']))
        ->postJson('/api/v1/farmers', [])
        ->assertForbidden();

    // Past the gate, the request is judged on its fields.
    actingAs(pgUser(['farmers.view', 'farmers.create']))
        ->postJson('/api/v1/farmers', [])
        ->assertStatus(422);
});

it('needs its own grant to create or delete a group', function () {
    $group = pgFarmer()->group;

    actingAs(pgUser(['groups.view', 'groups.update']))->postJson('/api/v1/groups', [])->assertForbidden();
    actingAs(pgUser(['groups.view', 'groups.update']))->deleteJson("/api/v1/groups/{$group->id}")->assertForbidden();
    actingAs(pgUser(['groups.view', 'groups.create']))->postJson('/api/v1/groups', [])->assertStatus(422);
});

it('needs an export grant to download a list, not just to read it', function (string $view, string $export, string $url) {
    actingAs(pgUser([$view]))->get($url)->assertForbidden();
    actingAs(pgUser([$view, $export]))->get($url)->assertOk();
})->with([
    'farmers' => ['farmers.view', 'farmers.export', '/api/v1/farmers/export'],
    'groups' => ['groups.view', 'groups.export', '/api/v1/groups/export'],
    'vouchers' => ['vouchers.view', 'vouchers.export', '/api/v1/vouchers/export'],
    'dealers' => ['dealers.view', 'dealers.export', '/api/v1/agro-dealers/export'],
    'redemptions' => ['redemptions.view', 'redemptions.export', '/api/v1/redemptions/export'],
]);

it('gives the recapture grant to no built-in role', function () {
    foreach (['officer', 'dealer', 'mne'] as $role) {
        expect(Role::findByName($role, 'web')->hasPermissionTo('farmers.recapture_biometrics'))->toBeFalse();
    }
});
