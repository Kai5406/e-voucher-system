<?php

use App\Models\AgroDealer;
use App\Models\Role;
use App\Models\User;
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

function dealerCtxActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function dealerPayload(array $overrides = []): array
{
    return array_merge([
        'shop_name' => 'Lilongwe Agri Supplies',
        'owner_name' => 'Patricia Phiri',
        'district_id' => testDistrict()->id,
        'village_id' => testVillage()->id,
        'section_id' => testSection()->id,
        'device_type' => 'SMARTPHONE',
    ], $overrides);
}

it('lets an admin list agro-dealers', function () {
    actingAs(dealerCtxActor('admin'), 'sanctum')
        ->getJson('/api/v1/agro-dealers')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

it('lets an admin create an agro-dealer with auto shop code', function () {
    $response = actingAs(dealerCtxActor('admin'), 'sanctum')
        ->postJson('/api/v1/agro-dealers', dealerPayload());

    $response->assertCreated()
        ->assertJsonPath('data.shop_name', 'Lilongwe Agri Supplies')
        ->assertJsonPath('data.accreditation_status', 'PENDING');

    expect($response->json('data.shop_code'))->toStartWith('AD-');
});

it('validates required dealer fields', function () {
    actingAs(dealerCtxActor('admin'), 'sanctum')
        ->postJson('/api/v1/agro-dealers', ['device_type' => 'INVALID'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['shop_name', 'owner_name', 'district_id', 'village_id', 'device_type']);
});

it('lets an admin update a dealer accreditation status', function () {
    $admin = dealerCtxActor('admin');
    $created = actingAs($admin, 'sanctum')
        ->postJson('/api/v1/agro-dealers', dealerPayload())
        ->json('data');

    actingAs($admin, 'sanctum')
        ->putJson("/api/v1/agro-dealers/{$created['id']}", dealerPayload(['accreditation_status' => 'ACCREDITED']))
        ->assertOk()
        ->assertJsonPath('data.accreditation_status', 'ACCREDITED');
});

it('lets an admin delete a dealer', function () {
    $admin = dealerCtxActor('admin');
    $created = actingAs($admin, 'sanctum')->postJson('/api/v1/agro-dealers', dealerPayload())->json('data');

    actingAs($admin, 'sanctum')->deleteJson("/api/v1/agro-dealers/{$created['id']}")->assertNoContent();
    expect(AgroDealer::find($created['id']))->toBeNull();
});

it('lets officers and M&E read dealers (oversight) but not modify them', function () {
    foreach (['officer', 'mne'] as $role) {
        actingAs(dealerCtxActor($role), 'sanctum')->getJson('/api/v1/agro-dealers')->assertOk();
        actingAs(dealerCtxActor($role), 'sanctum')
            ->postJson('/api/v1/agro-dealers', dealerPayload())
            ->assertForbidden();
    }
});

it('forbids dealers from listing dealers (no dealers.view)', function () {
    actingAs(dealerCtxActor('dealer'), 'sanctum')->getJson('/api/v1/agro-dealers')->assertForbidden();
});

it('rejects unauthenticated dealer access', function () {
    getJson('/api/v1/agro-dealers')->assertUnauthorized();
});
