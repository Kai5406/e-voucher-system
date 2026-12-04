<?php

use App\Models\AgroDealer;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PermissionsService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Agro-dealers over selling points (2026-12-04), as FISP does it: the
 * company (SFFRFM) sells at one or more selling points, and each point has
 * one Dealer user at the counter.
 */
beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

function supplierAdmin(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function supplierPoint(string $name): AgroDealer
{
    return AgroDealer::create([
        'shop_code' => 'AD-'.strtoupper(substr(md5($name), 0, 6)),
        'shop_name' => $name,
        'owner_name' => 'SFFRFM',
        'district_id' => testDistrict()->id,
        'epa_id' => testEpa()->id,
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
    ]);
}

it('creates an agro-dealer with its selling points', function () {
    $main = supplierPoint('SFFRFM');
    $boma = supplierPoint('SFFRFM Balaka Boma');

    actingAs(supplierAdmin(), 'sanctum')
        ->postJson('/api/v1/suppliers', [
            'code' => 'sffrfm',
            'name' => 'Smallholder Farmers Fertilizer Revolving Fund of Malawi',
            'selling_point_ids' => [$main->id, $boma->id],
        ])
        ->assertCreated()
        ->assertJsonPath('data.code', 'SFFRFM')
        ->assertJsonPath('data.selling_points_count', 2)
        ->assertJsonCount(2, 'data.selling_points');

    expect($boma->suppliers()->pluck('code')->all())->toBe(['SFFRFM']);
});

it('keeps the selling point user and code when it is linked', function () {
    $user = User::factory()->dealer()->create();
    $point = supplierPoint('SFFRFM Balaka Boma');
    $point->update(['user_id' => $user->id]);
    $code = $point->shop_code;

    actingAs(supplierAdmin(), 'sanctum')
        ->postJson('/api/v1/suppliers', ['code' => 'SFFRFM', 'name' => 'SFFRFM', 'selling_point_ids' => [$point->id]])
        ->assertCreated();

    $point->refresh();
    expect($point->user_id)->toBe($user->id)
        ->and($point->shop_code)->toBe($code);
});

it('refuses a second agro-dealer with the same code', function () {
    $admin = supplierAdmin();
    actingAs($admin, 'sanctum')->postJson('/api/v1/suppliers', ['code' => 'SFFRFM', 'name' => 'A'])->assertCreated();

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/suppliers', ['code' => 'SFFRFM', 'name' => 'B'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
});

it('sets the agro-dealers from the selling point form', function () {
    $supplier = Supplier::create(['code' => 'SFFRFM', 'name' => 'SFFRFM']);
    $point = supplierPoint('SFFRFM Balaka Boma');

    actingAs(supplierAdmin(), 'sanctum')
        ->putJson("/api/v1/agro-dealers/{$point->id}", [
            'shop_name' => $point->shop_name,
            'owner_name' => $point->owner_name,
            'district_id' => $point->district_id,
            'epa_id' => $point->epa_id,
            'device_type' => 'SMARTPHONE',
            'supplier_ids' => [$supplier->id],
        ])
        ->assertOk()
        ->assertJsonPath('data.suppliers.0.code', 'SFFRFM');
});

it('replaces the selling points on edit', function () {
    $supplier = Supplier::create(['code' => 'SFFRFM', 'name' => 'SFFRFM']);
    $old = supplierPoint('Old point');
    $new = supplierPoint('New point');
    $supplier->sellingPoints()->attach($old->id);

    actingAs(supplierAdmin(), 'sanctum')
        ->putJson("/api/v1/suppliers/{$supplier->id}", ['code' => 'SFFRFM', 'name' => 'SFFRFM', 'selling_point_ids' => [$new->id]])
        ->assertOk()
        ->assertJsonPath('data.selling_points.0.shop_name', 'New point')
        ->assertJsonCount(1, 'data.selling_points');
});

it('does not let a counter user change the agro-dealers', function () {
    actingAs(supplierAdmin('dealer'), 'sanctum')
        ->postJson('/api/v1/suppliers', ['code' => 'X', 'name' => 'X'])
        ->assertForbidden();
});
