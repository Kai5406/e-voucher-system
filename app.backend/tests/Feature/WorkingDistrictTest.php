<?php

use App\Models\District;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

/**
 * The officer's working district (2026-11-01): set on the web console, the
 * handset follows it and may set it only while it is empty.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function wdDistrict(string $code): District
{
    return District::query()->where('code', $code)->firstOr(fn () => District::query()->forceCreate([
        'code' => $code, 'name' => 'District '.$code, 'vote_code' => '9'.substr(md5($code), 0, 2),
    ]));
}

function wdOfficer(): User
{
    $user = User::factory()->create(['user_type' => User::TYPE_INTERNAL]);
    $user->assignRole('officer');

    return $user;
}

it('lets the handset set an empty district once', function () {
    $officer = wdOfficer();
    $balaka = wdDistrict('WD1');

    actingAs($officer)->postJson('/api/v1/auth/me/working-district', ['district_id' => $balaka->id])
        ->assertOk()
        ->assertJsonPath('data.working_district.id', $balaka->id)
        ->assertJsonPath('data.working_district.name', $balaka->name);

    expect($officer->fresh()->working_district_id)->toBe($balaka->id);
});

it('refuses a handset changing a district already set', function () {
    $officer = wdOfficer();
    $officer->forceFill(['working_district_id' => wdDistrict('WD1')->id])->save();

    actingAs($officer)->postJson('/api/v1/auth/me/working-district', ['district_id' => wdDistrict('WD2')->id])
        ->assertStatus(409);

    expect($officer->fresh()->working_district_id)->toBe(wdDistrict('WD1')->id);
});

it('takes the same district again as a no-op, so a retry is safe', function () {
    $officer = wdOfficer();
    $officer->forceFill(['working_district_id' => wdDistrict('WD1')->id])->save();

    actingAs($officer)->postJson('/api/v1/auth/me/working-district', ['district_id' => wdDistrict('WD1')->id])
        ->assertOk();
});

it('lets the console change it, and me reports it', function () {
    $admin = User::factory()->create(['user_type' => User::TYPE_INTERNAL]);
    $admin->assignRole('admin');
    $officer = wdOfficer();
    $officer->forceFill(['working_district_id' => wdDistrict('WD1')->id])->save();

    actingAs($admin)->putJson("/api/v1/users/{$officer->id}", [
        'name' => $officer->name,
        'email' => $officer->email,
        'user_type' => User::TYPE_INTERNAL,
        'roles' => ['officer'],
        'working_district_id' => wdDistrict('WD2')->id,
    ])->assertOk();

    actingAs($officer->fresh())->getJson('/api/v1/auth/me')
        ->assertJsonPath('data.working_district_id', wdDistrict('WD2')->id);
});

it('keeps the district when an older console form leaves the field out', function () {
    $admin = User::factory()->create(['user_type' => User::TYPE_INTERNAL]);
    $admin->assignRole('admin');
    $officer = wdOfficer();
    $officer->forceFill(['working_district_id' => wdDistrict('WD1')->id])->save();

    actingAs($admin)->putJson("/api/v1/users/{$officer->id}", [
        'name' => 'Renamed',
        'email' => $officer->email,
        'user_type' => User::TYPE_INTERNAL,
        'roles' => ['officer'],
    ])->assertOk();

    expect($officer->fresh()->working_district_id)->toBe(wdDistrict('WD1')->id);
});
