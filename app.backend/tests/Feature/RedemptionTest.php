<?php

use App\Enums\VoucherCodeFormat;
use App\Models\AgroDealer;
use App\Models\AuditEvent;
use App\Models\Redemption;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\Season;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Voucher;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\SettingsService;
use App\Services\VoucherService;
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

function redeemerActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * Create season, package, group, validated farmer, voucher, accredited dealer
 * (with a linked dealer user). Returns everything as an array.
 *
 * @return array{voucher: Voucher, dealer: AgroDealer, dealerUser: User}
 */
function setupRedemptionCtx(): array
{
    Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);

    $package = (new PackageService)->create([
        'season_id' => Season::query()->where('is_active', true)->value('id'),
        'name' => 'Starter Pack',
        'type' => 'FERTILIZER',
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
    ]);

    $district = testDistrict();
    $epa = testEpa();
    $group = (new GroupService)->create(array_merge([
        'name' => 'Chimwemwe Club',
        'type' => 'CLUB',
        'district_id' => $district->id,
        'epa_id' => $epa->id,
    ]));
    clearForAllocation($group);

    $farmer = (new FarmerService)->create([
        'group_id' => $group->id,
        'full_name' => 'John Phiri',
        'national_id' => 'NID-'.uniqid(),
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 34,
        'household_size' => 5,
        'validation_status' => 'VALIDATED',
    ]);

    $voucher = app(VoucherService::class)->allocate([
        'farmer_id' => $farmer->id,
        'package_id' => $package->id,
    ]);

    $dealerUser = User::factory()->dealer()->create();
    $dealerUser->assignRole('dealer');

    $dealer = AgroDealer::create([
        'shop_code' => 'AD-TEST'.substr(uniqid(), -3),
        'shop_name' => 'Test Shop',
        'owner_name' => 'Owner',
        'district_id' => $district->id,
        'epa_id' => $epa->id,
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
        'user_id' => $dealerUser->id,
    ]);

    return compact('voucher', 'dealer', 'dealerUser');
}

it('lets a dealer look up a voucher by its code', function () {
    ['voucher' => $voucher, 'dealerUser' => $user] = setupRedemptionCtx();

    actingAs($user, 'sanctum')
        ->getJson('/api/v1/vouchers/lookup?code='.$voucher->voucher_code)
        ->assertOk()
        ->assertJsonPath('data.voucher_code', $voucher->voucher_code)
        ->assertJsonPath('data.status', 'ISSUED');
});

it('returns 404 when looking up an unknown voucher code', function () {
    ['dealerUser' => $user] = setupRedemptionCtx();

    actingAs($user, 'sanctum')
        ->getJson('/api/v1/vouchers/lookup?code=V-NOPE99')
        ->assertNotFound();
});

it('lets a dealer redeem an ISSUED voucher (auto-resolves their dealer)', function () {
    ['voucher' => $voucher, 'dealerUser' => $user] = setupRedemptionCtx();

    $response = actingAs($user, 'sanctum')
        ->postJson('/api/v1/redemptions', ['voucher_id' => $voucher->id, 'verification_method' => 'NATIONAL_ID']);

    $response->assertCreated()
        ->assertJsonPath('data.voucher.status', 'REDEEMED')
        // Stakeholder requirement: receipt names the human who confirmed.
        ->assertJsonPath('data.redeemed_by.id', $user->id)
        ->assertJsonPath('data.redeemed_by.name', $user->name);

    $voucher->refresh();
    expect($voucher->status)->toBe('REDEEMED');
    expect($voucher->redeemed_at)->not->toBeNull();
    expect(Redemption::where('voucher_id', $voucher->id)->exists())->toBeTrue();
});

it('rejects redemption of an already-REDEEMED voucher', function () {
    ['voucher' => $voucher, 'dealerUser' => $user] = setupRedemptionCtx();

    actingAs($user, 'sanctum')->postJson('/api/v1/redemptions', ['voucher_id' => $voucher->id, 'verification_method' => 'NATIONAL_ID'])->assertCreated();
    actingAs($user, 'sanctum')
        ->postJson('/api/v1/redemptions', ['voucher_id' => $voucher->id, 'verification_method' => 'NATIONAL_ID'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['voucher_id']);
});

it('rejects redemption of a CANCELLED voucher', function () {
    ['voucher' => $voucher, 'dealerUser' => $user] = setupRedemptionCtx();
    $voucher->update(['status' => 'CANCELLED']);

    actingAs($user, 'sanctum')
        ->postJson('/api/v1/redemptions', ['voucher_id' => $voucher->id, 'verification_method' => 'NATIONAL_ID'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['voucher_id']);
});

it('rejects redemption when the user has no linked dealer + audits the failure', function () {
    ['voucher' => $voucher] = setupRedemptionCtx();
    $loneDealer = redeemerActor('dealer'); // unlinked

    $response = actingAs($loneDealer, 'sanctum')
        ->postJson('/api/v1/redemptions', ['voucher_id' => $voucher->id, 'verification_method' => 'NATIONAL_ID'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['agro_dealer_id']);

    // The friendly message should tell the user where to go to fix it,
    // not just "no agro-dealer linked".
    $message = $response->json('errors.agro_dealer_id.0');
    expect($message)->toContain('Agro-dealers')->toContain('Linked user');

    // Investigators can spot repeated failures — every attempt audits.
    $event = AuditEvent::query()
        ->where('action', 'redemption.failed')
        ->where('actor_id', $loneDealer->id)
        ->first();
    expect($event)->not->toBeNull();
    expect($event->outcome)->toBe(AuditEvent::OUTCOME_FAILURE);
    expect($event->meta['reason'])->toBe('unlinked_dealer');
    expect($event->meta['voucher_id'])->toBe($voucher->id);
});

it('flags the dealer dashboard as unlinked when the user has no AgroDealer row', function () {
    $loneDealer = redeemerActor('dealer');

    $payload = actingAs($loneDealer, 'sanctum')
        ->getJson('/api/v1/dealer/dashboard')
        ->assertOk()
        ->json('data');

    expect($payload['dealer'])->toBeNull();
    expect($payload['unlinked'])->toBeTrue();
});

it('flags the dealer dashboard as not-unlinked when the user has a shop', function () {
    ['dealerUser' => $user] = setupRedemptionCtx();

    $payload = actingAs($user, 'sanctum')
        ->getJson('/api/v1/dealer/dashboard')
        ->assertOk()
        ->json('data');

    expect($payload['dealer'])->not->toBeNull();
    expect($payload['unlinked'])->toBeFalse();
});

it('lets an admin/officer/M&E list redemptions; dealer cannot list all', function () {
    ['voucher' => $voucher, 'dealerUser' => $dealerUser] = setupRedemptionCtx();
    actingAs($dealerUser, 'sanctum')->postJson('/api/v1/redemptions', ['voucher_id' => $voucher->id, 'verification_method' => 'NATIONAL_ID'])->assertCreated();

    actingAs(redeemerActor('admin'), 'sanctum')->getJson('/api/v1/redemptions')->assertOk();
    actingAs(redeemerActor('officer'), 'sanctum')->getJson('/api/v1/redemptions')->assertOk();
    actingAs(redeemerActor('mne'), 'sanctum')->getJson('/api/v1/redemptions')->assertOk();
    actingAs($dealerUser, 'sanctum')->getJson('/api/v1/redemptions')->assertForbidden();
});

it('rejects unauthenticated voucher lookup and redemption', function () {
    getJson('/api/v1/vouchers/lookup?code=V-WHATEVER')->assertUnauthorized();
    getJson('/api/v1/redemptions')->assertUnauthorized();
});

it('returns a rich lookup payload with package items, gates, and dealer match', function () {
    ['voucher' => $voucher, 'dealerUser' => $user] = setupRedemptionCtx();

    $response = actingAs($user, 'sanctum')
        ->getJson('/api/v1/vouchers/lookup?code='.$voucher->voucher_code)
        ->assertOk();

    // Back-compat fields preserved.
    $response->assertJsonPath('data.voucher_code', $voucher->voucher_code);
    $response->assertJsonPath('data.status', 'ISSUED');

    // Rich payload structure.
    $response->assertJsonStructure([
        'data' => [
            'voucher' => ['id', 'code', 'status', 'package_type'],
            'farmer' => ['full_name', 'farmer_code', 'validation_status', 'group' => ['district']],
            'package' => ['name', 'type', 'items'],
            'season' => ['name', 'is_active'],
            'gates' => ['farmer_validated', 'voucher_active', 'season_active', 'not_expired'],
            'dealer_match' => ['dealer_district', 'farmer_district', 'matches'],
            'ready_to_redeem',
        ],
    ]);

    expect($response->json('data.gates.farmer_validated'))->toBeTrue();
    expect($response->json('data.gates.voucher_active'))->toBeTrue();
    expect($response->json('data.ready_to_redeem'))->toBeTrue();
    expect(count($response->json('data.package.items')))->toBe(1);
    expect($response->json('data.package.items.0.input_name'))->toBe('NPK');
});

it('reports redemption details when looking up an already-redeemed voucher', function () {
    ['voucher' => $voucher, 'dealerUser' => $user] = setupRedemptionCtx();
    actingAs($user, 'sanctum')->postJson('/api/v1/redemptions', ['voucher_id' => $voucher->id, 'verification_method' => 'NATIONAL_ID'])->assertCreated();

    $response = actingAs($user, 'sanctum')
        ->getJson('/api/v1/vouchers/lookup?code='.$voucher->voucher_code)
        ->assertOk();

    expect($response->json('data.status'))->toBe('REDEEMED');
    expect($response->json('data.gates.voucher_active'))->toBeFalse();
    expect($response->json('data.ready_to_redeem'))->toBeFalse();
    expect($response->json('data.redemption.dealer.shop_name'))->toBe('Test Shop');
});

it('uppercases the lookup code for case-insensitive match', function () {
    ['voucher' => $voucher, 'dealerUser' => $user] = setupRedemptionCtx();
    $lower = strtolower($voucher->voucher_code);

    actingAs($user, 'sanctum')
        ->getJson('/api/v1/vouchers/lookup?code='.$lower)
        ->assertOk()
        ->assertJsonPath('data.voucher_code', $voucher->voucher_code);
});

it('returns dealer dashboard with today count + recent redemptions', function () {
    ['voucher' => $voucher, 'dealerUser' => $user] = setupRedemptionCtx();
    actingAs($user, 'sanctum')->postJson('/api/v1/redemptions', ['voucher_id' => $voucher->id, 'verification_method' => 'NATIONAL_ID'])->assertCreated();

    $response = actingAs($user, 'sanctum')
        ->getJson('/api/v1/dealer/dashboard')
        ->assertOk();

    expect($response->json('data.dealer.shop_name'))->toBe('Test Shop');
    expect($response->json('data.today.count'))->toBe(1);
    expect(count($response->json('data.recent')))->toBe(1);
    expect($response->json('data.recent.0.voucher_code'))->toBe($voucher->voucher_code);
});

it('returns empty dealer dashboard when user has no linked dealer', function () {
    $unlinked = redeemerActor('dealer');

    $response = actingAs($unlinked, 'sanctum')
        ->getJson('/api/v1/dealer/dashboard')
        ->assertOk();

    expect($response->json('data.dealer'))->toBeNull();
    expect($response->json('data.today.count'))->toBe(0);
    expect($response->json('data.recent'))->toBe([]);
});

// PMU, November 2026: "The Redemption Portal should be accessed by the
// system admin". The admin is linked to no shop, so they pick one.

it('lets the admin redeem at a shop they pick', function () {
    ['voucher' => $voucher, 'dealer' => $dealer] = setupRedemptionCtx();
    $admin = redeemerActor('admin');

    actingAs($admin, 'sanctum')
        ->getJson('/api/v1/dealer/dashboard')
        ->assertOk()
        ->assertJsonPath('data.picks_shop', true)
        ->assertJsonPath('data.unlinked', false)
        ->assertJsonPath('data.dealer', null);

    actingAs($admin, 'sanctum')
        ->getJson('/api/v1/dealer/dashboard?agro_dealer_id='.$dealer->id)
        ->assertOk()
        ->assertJsonPath('data.dealer.id', $dealer->id)
        ->assertJsonPath('data.picks_shop', true);

    actingAs($admin, 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $voucher->id,
            'verification_method' => 'NATIONAL_ID',
            'agro_dealer_id' => $dealer->id,
        ])
        ->assertCreated()
        ->assertJsonPath('data.redeemed_by.id', $admin->id);

    expect(Redemption::where('voucher_id', $voucher->id)->value('agro_dealer_id'))->toBe($dealer->id);
});

it('refuses a dealer who names another shop', function () {
    ['voucher' => $voucher, 'dealerUser' => $dealerUser] = setupRedemptionCtx();
    $other = AgroDealer::create([
        'shop_code' => 'AD-OTHER',
        'shop_name' => 'Other Shop',
        'owner_name' => 'Someone',
        'district_id' => testDistrict()->id,
        'epa_id' => testEpa()->id,
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
    ]);

    actingAs($dealerUser, 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $voucher->id,
            'verification_method' => 'NATIONAL_ID',
            'agro_dealer_id' => $other->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['agro_dealer_id']);

    expect(Redemption::where('voucher_id', $voucher->id)->exists())->toBeFalse();
});

it('still lets a dealer name their own shop', function () {
    ['voucher' => $voucher, 'dealer' => $dealer, 'dealerUser' => $dealerUser] = setupRedemptionCtx();

    actingAs($dealerUser, 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $voucher->id,
            'verification_method' => 'NATIONAL_ID',
            'agro_dealer_id' => $dealer->id,
        ])
        ->assertCreated();
});

it('gives the any-shop grant to no role by default', function () {
    foreach (['officer', 'dealer', 'mne'] as $role) {
        expect(redeemerActor($role)->can('redemptions.any_shop'))->toBeFalse();
    }
    expect(redeemerActor('admin')->can('redemptions.any_shop'))->toBeTrue();
});

it('tells the counter what the voucher numbers of this office look like', function () {
    ['dealerUser' => $user] = setupRedemptionCtx();
    RosterEntry::create([
        'source_file' => 'ILSA.xlsx',
        'source_sheet' => 'Dowa East',
        'source_row' => 2,
        'source_fo_code' => 'IL-DAE-01',
        'source_name' => 'Jane Banda',
    ]);

    app(SettingsService::class)->setVoucherCodeFormat(VoucherCodeFormat::SEQUENTIAL);
    $numbers = actingAs($user, 'sanctum')->getJson('/api/v1/dealer/dashboard')
        ->assertOk()->json('data.voucher_numbers');
    expect($numbers)->toBe(['format' => 'SEQUENTIAL', 'example' => 'IL-DAE-01-0001', 'shared' => false]);

    RosterEntry::query()->update(['source_serial' => 'BLK019-0045']);
    app(SettingsService::class)->setVoucherCodeFormat(VoucherCodeFormat::PROVIDED);
    $numbers = actingAs($user, 'sanctum')->getJson('/api/v1/dealer/dashboard')
        ->assertOk()->json('data.voucher_numbers');
    expect($numbers)->toBe(['format' => 'PROVIDED', 'example' => 'BLK019-0045', 'shared' => true]);
});

it('tells an unlinked counter the voucher number format too', function () {
    $numbers = actingAs(redeemerActor('dealer'), 'sanctum')
        ->getJson('/api/v1/dealer/dashboard')
        ->assertOk()->json('data.voucher_numbers');

    expect($numbers['format'])->toBeIn(['RANDOM', 'SEQUENTIAL', 'PROVIDED']);
    expect($numbers['example'])->not->toBe('');
});

it('records the agro-dealer when the selling point sells for one', function () {
    ['voucher' => $voucher, 'dealer' => $dealer, 'dealerUser' => $user] = setupRedemptionCtx();
    $supplier = Supplier::create(['code' => 'SFFRFM', 'name' => 'SFFRFM']);
    $supplier->sellingPoints()->attach($dealer->id);

    actingAs($user, 'sanctum')
        ->postJson('/api/v1/redemptions', ['voucher_id' => $voucher->id, 'verification_method' => 'NATIONAL_ID'])
        ->assertCreated();

    expect(Redemption::where('voucher_id', $voucher->id)->pluck('supplier_id')->unique()->all())->toBe([$supplier->id]);
});

it('leaves the agro-dealer empty at a point that sells for none or several', function () {
    ['voucher' => $voucher, 'dealer' => $dealer, 'dealerUser' => $user] = setupRedemptionCtx();
    foreach (['SFFRFM', 'ADMARC'] as $code) {
        Supplier::create(['code' => $code, 'name' => $code])->sellingPoints()->attach($dealer->id);
    }

    actingAs($user, 'sanctum')
        ->postJson('/api/v1/redemptions', ['voucher_id' => $voucher->id, 'verification_method' => 'NATIONAL_ID'])
        ->assertCreated();

    expect(Redemption::where('voucher_id', $voucher->id)->whereNotNull('supplier_id')->exists())->toBeFalse();
});
