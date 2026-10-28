<?php

use App\Models\AgroDealer;
use App\Models\Farmer;
use App\Models\OutboxMessage;
use App\Models\Package;
use App\Models\Redemption;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Models\Voucher;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\RedemptionService;
use App\Services\VoucherService;
use App\Support\PermissionsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
});

/**
 * A season, a two-input package (partial or not), a validated group with a
 * chairperson and a member, a voucher for the member, and an accredited shop
 * with a linked dealer user.
 *
 * @return array{voucher: Voucher, package: Package, member: Farmer, chair: Farmer, dealer: AgroDealer, dealerUser: User, seasonId: string}
 */
function partialCtx(bool $allowsPartial = true): array
{
    $season = Season::create(['name' => '2026/27', 'year' => 2026, 'is_active' => true]);

    $package = (new PackageService)->create([
        'season_id' => $season->id,
        'name' => 'Basal + Top Dressing',
        'type' => 'FERTILIZER',
        'allows_partial_redemption' => $allowsPartial,
        'items' => [
            ['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50, 'order' => 0],
            ['input_name' => 'Urea', 'unit' => 'kg', 'quantity' => 50, 'order' => 1],
        ],
    ]);

    $district = testDistrict();
    $epa = testEpa();
    $group = (new GroupService)->create([
        'name' => 'Tikondane Club',
        'type' => 'CLUB',
        'district_id' => $district->id,
        'epa_id' => $epa->id,
    ]);
    clearForAllocation($group);

    $farmers = new FarmerService;
    $chair = $farmers->create([
        'group_id' => $group->id, 'full_name' => 'Mary Banda', 'national_id' => 'CH000001',
        'phone' => '0999000001', 'gender' => 'F', 'age' => 45, 'household_size' => 6,
        'office_role' => 'CHAIRPERSON', 'validation_status' => 'VALIDATED',
    ]);
    $member = $farmers->create([
        'group_id' => $group->id, 'full_name' => 'John Phiri', 'national_id' => 'ME000001',
        'phone' => '0999000002', 'gender' => 'M', 'age' => 34, 'household_size' => 5,
        'validation_status' => 'VALIDATED',
    ]);

    $voucher = app(VoucherService::class)->allocate([
        'farmer_id' => $member->id,
        'package_id' => $package->id,
    ]);

    $dealerUser = User::factory()->dealer()->create();
    $dealerUser->assignRole('dealer');
    $dealer = AgroDealer::create([
        'shop_code' => 'SHOP'.substr(uniqid(), -4),
        'shop_name' => 'Kanengo Agro Supplies',
        'owner_name' => 'Owner',
        'district_id' => $district->id,
        'epa_id' => $epa->id,
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
        'user_id' => $dealerUser->id,
    ]);

    return compact('voucher', 'package', 'member', 'chair', 'dealer', 'dealerUser') + ['seasonId' => $season->id];
}

function itemId(Package $package, string $name): string
{
    return $package->items->firstWhere('input_name', $name)->id;
}

// ─────────────────────────────────────────────────────────────────────────────
// The package decides
// ─────────────────────────────────────────────────────────────────────────────

it('refuses a subset when the package must be collected whole, and names what is owed', function () {
    $ctx = partialCtx(allowsPartial: false);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
            'items' => [itemId($ctx['package'], 'NPK')],
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.items.0', 'This package must be collected in full: NPK 50kg, Urea 50kg.');

    expect($ctx['voucher']->fresh()->status)->toBe('ISSUED')
        ->and(Redemption::count())->toBe(0);
});

it('still collects a whole-only package in one visit', function () {
    $ctx = partialCtx(allowsPartial: false);

    $response = actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', ['voucher_id' => $ctx['voucher']->id, 'verification_method' => 'NATIONAL_ID'])
        ->assertCreated();

    expect($response->json('data.completes_voucher'))->toBeTrue()
        ->and(collect($response->json('data.redemptions'))->pluck('input_name')->all())->toBe(['NPK', 'Urea'])
        ->and($response->json('data.remaining'))->toBe([])
        ->and($ctx['voucher']->fresh()->status)->toBe('REDEEMED');
});

// ─────────────────────────────────────────────────────────────────────────────
// Every input is its own transaction
// ─────────────────────────────────────────────────────────────────────────────

it('writes one transaction per input even when the whole package goes out at once', function () {
    $ctx = partialCtx();

    $response = actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
            'client_reference' => 'handset-1:visit-7',
            // Compulsory from a counter handset since October 2026, the same
            // as registration.
            'gps_lat' => -13.9626,
            'gps_lng' => 33.7741,
        ])
        ->assertCreated();

    // Two bags, two rows. Nothing is lumped into a "visit" record.
    $rows = Redemption::where('voucher_id', $ctx['voucher']->id)->orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('input_name')->all())->toBe(['NPK', 'Urea'])
        ->and($rows->pluck('package_item_id')->all())->toBe([itemId($ctx['package'], 'NPK'), itemId($ctx['package'], 'Urea')])
        ->and($rows->pluck('quantity')->all())->toBe([50.0, 50.0])
        ->and($rows->pluck('agro_dealer_id')->unique()->all())->toBe([$ctx['dealer']->id])
        ->and($rows->pluck('client_reference')->unique()->all())->toBe(['handset-1:visit-7'])
        ->and($rows->pluck('redeemed_at')->map->toIso8601String()->unique())->toHaveCount(1);

    // Only the row that handed over the last input completes the voucher,
    // so counting that flag counts vouchers, not bags.
    expect($rows->pluck('completes_voucher')->all())->toBe([false, true])
        ->and(Redemption::where('completes_voucher', true)->count())->toBe(1);

    // The answer carries every row, and the voucher once.
    expect($response->json('data.redemptions'))->toHaveCount(2)
        ->and($response->json('data.voucher.status'))->toBe('REDEEMED')
        ->and($response->json('data.completes_voucher'))->toBeTrue();

    // One text, naming both bags — not one text per bag.
    $sms = OutboxMessage::where('template_code', 'like', 'VOUCHER_%REDEEMED')->get();
    expect($sms)->toHaveCount(1)
        ->and($sms->first()->template_code)->toBe('VOUCHER_REDEEMED')
        ->and($sms->first()->variables['collected'])->toBe('NPK 50kg, Urea 50kg');
});

it('lists every input as its own row', function () {
    $ctx = partialCtx();
    app(RedemptionService::class)->redeem(['voucher_id' => $ctx['voucher']->id, 'verification_method' => 'NATIONAL_ID', 'agro_dealer_id' => $ctx['dealer']->id]);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $rows = actingAs($admin, 'sanctum')
        ->getJson('/api/v1/redemptions?all=1')
        ->assertOk()
        ->json('data');

    expect($rows)->toHaveCount(2)
        ->and(collect($rows)->pluck('input_name')->sort()->values()->all())->toBe(['NPK', 'Urea'])
        ->and(collect($rows)->pluck('voucher.voucher_code')->unique()->all())->toBe([$ctx['voucher']->voucher_code]);
});

// ─────────────────────────────────────────────────────────────────────────────
// Collecting over two visits
// ─────────────────────────────────────────────────────────────────────────────

it('collects one input, leaves the voucher part-redeemed, and tells the farmer what is still owed', function () {
    $ctx = partialCtx();

    $response = actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
            'items' => [itemId($ctx['package'], 'NPK')],
        ])
        ->assertCreated();

    expect($response->json('data.completes_voucher'))->toBeFalse()
        ->and(collect($response->json('data.redemptions'))->pluck('input_name')->all())->toBe(['NPK'])
        ->and(collect($response->json('data.remaining'))->pluck('input_name')->all())->toBe(['Urea']);

    $voucher = $ctx['voucher']->fresh();
    expect($voucher->status)->toBe('PARTIALLY_REDEEMED')
        ->and($voucher->redeemed_at)->toBeNull();

    // The SMS is the only written record the farmer holds of what they can
    // still collect, so it has to say so in words.
    $sms = OutboxMessage::where('template_code', 'VOUCHER_PARTIALLY_REDEEMED')->sole();
    expect($sms->variables['collected'])->toBe('NPK 50kg')
        ->and($sms->variables['remaining'])->toBe('Urea 50kg')
        ->and($sms->variables['collected_by'])->toBe('you')
        ->and(OutboxMessage::where('template_code', 'VOUCHER_REDEEMED')->exists())->toBeFalse();
});

it('completes the voucher on the visit that collects the last input', function () {
    $ctx = partialCtx();
    $service = app(RedemptionService::class);

    $service->redeem([
        'voucher_id' => $ctx['voucher']->id,
        'verification_method' => 'NATIONAL_ID',
        'agro_dealer_id' => $ctx['dealer']->id,
        'items' => [itemId($ctx['package'], 'NPK')],
    ]);

    // No `items` on the second visit: "everything still outstanding".
    $this->travel(3)->days();
    $second = $service->redeem([
        'voucher_id' => $ctx['voucher']->id,
        'verification_method' => 'NATIONAL_ID',
        'agro_dealer_id' => $ctx['dealer']->id,
    ]);

    expect($second->completesVoucher())->toBeTrue()
        ->and($second->redemptions->pluck('input_name')->all())->toBe(['Urea'])
        ->and($second->remaining)->toBeEmpty();

    $voucher = $ctx['voucher']->fresh();
    expect($voucher->status)->toBe('REDEEMED')
        ->and($voucher->redeemed_at)->not->toBeNull()
        ->and(Redemption::where('voucher_id', $voucher->id)->count())->toBe(2)
        ->and(Redemption::where('voucher_id', $voucher->id)->pluck('redeemed_at')->unique())->toHaveCount(2);

    expect(OutboxMessage::where('template_code', 'VOUCHER_REDEEMED')->exists())->toBeTrue();
});

it('will not hand over the same input twice, and says where it went', function () {
    $ctx = partialCtx();
    $service = app(RedemptionService::class);

    $service->redeem([
        'voucher_id' => $ctx['voucher']->id,
        'verification_method' => 'NATIONAL_ID',
        'agro_dealer_id' => $ctx['dealer']->id,
        'items' => [itemId($ctx['package'], 'NPK')],
    ]);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
            'items' => [itemId($ctx['package'], 'NPK')],
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.items.0', 'NPK 50kg was already collected on '.now()->format('d/m/Y').' at Kanengo Agro Supplies.');
});

it('refuses an input that is not part of the package', function () {
    $ctx = partialCtx();
    $other = (new PackageService)->create([
        'season_id' => $ctx['seasonId'],
        'name' => 'Seed Pack',
        'type' => 'SEEDS',
        'items' => [['input_name' => 'Maize seed', 'unit' => 'kg', 'quantity' => 10]],
    ]);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
            'items' => [itemId($other, 'Maize seed')],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['items']);
});

it('refuses a fully redeemed voucher plainly', function () {
    $ctx = partialCtx();
    app(RedemptionService::class)->redeem(['voucher_id' => $ctx['voucher']->id, 'verification_method' => 'NATIONAL_ID', 'agro_dealer_id' => $ctx['dealer']->id]);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', ['voucher_id' => $ctx['voucher']->id, 'verification_method' => 'NATIONAL_ID'])
        ->assertStatus(422)
        ->assertJsonPath('errors.voucher_id.0', 'This voucher has already been fully redeemed.');
});

// ─────────────────────────────────────────────────────────────────────────────
// A part-collected voucher is a live one
// ─────────────────────────────────────────────────────────────────────────────

it('cannot be cancelled once part of it has been collected', function () {
    $ctx = partialCtx();
    app(RedemptionService::class)->redeem([
        'voucher_id' => $ctx['voucher']->id,
        'verification_method' => 'NATIONAL_ID',
        'agro_dealer_id' => $ctx['dealer']->id,
        'items' => [itemId($ctx['package'], 'NPK')],
    ]);

    expect(fn () => app(VoucherService::class)->cancel($ctx['voucher']->fresh()))
        ->toThrow(ValidationException::class, 'Part of this voucher has already been collected');
});

it('still blocks a second voucher for the same entitlement while part-collected', function () {
    $ctx = partialCtx();
    app(RedemptionService::class)->redeem([
        'voucher_id' => $ctx['voucher']->id,
        'verification_method' => 'NATIONAL_ID',
        'agro_dealer_id' => $ctx['dealer']->id,
        'items' => [itemId($ctx['package'], 'NPK')],
    ]);

    // The farmer holds the first bag. Issuing the same entitlement again
    // would be two vouchers for one bag of top dressing.
    expect(fn () => app(VoucherService::class)->allocate([
        'farmer_id' => $ctx['member']->id,
        'package_id' => $ctx['package']->id,
    ]))->toThrow(ValidationException::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// A group leader collecting for a member
// ─────────────────────────────────────────────────────────────────────────────

it('lets the chairperson collect for a member of their group, on the record', function () {
    $ctx = partialCtx();

    $response = actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
            'items' => [itemId($ctx['package'], 'NPK')],
            'collected_by' => 'GROUP_LEADER',
            'collected_by_farmer_id' => $ctx['chair']->id,
        ])
        ->assertCreated();

    expect($response->json('data.collected_by'))->toBe('GROUP_LEADER')
        ->and($response->json('data.collector.full_name'))->toBe('Mary Banda')
        ->and($response->json('data.collector.office_role'))->toBe('CHAIRPERSON');

    // The farmer who sent nobody has to be able to read exactly who claimed
    // to have been sent.
    $sms = OutboxMessage::where('template_code', 'VOUCHER_PARTIALLY_REDEEMED')->sole();
    expect($sms->variables['collected_by'])->toBe('Mary Banda (Chairperson)');
});

it('refuses a collector who is not a leader of that group', function () {
    $ctx = partialCtx();

    // A plain member of the same group: no office.
    $peer = (new FarmerService)->create([
        'group_id' => $ctx['member']->group_id, 'full_name' => 'Grace Moyo', 'national_id' => 'PE000009',
        'phone' => '0999000009', 'gender' => 'F', 'age' => 29, 'household_size' => 3,
        'validation_status' => 'VALIDATED',
    ]);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
            'collected_by' => 'GROUP_LEADER',
            'collected_by_farmer_id' => $peer->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.collected_by_farmer_id.0', 'Grace Moyo is a member of the group but holds no office. Only the chairperson, secretary or treasurer may collect for a member.');

    // A leader, but of a different group.
    $otherGroup = (new GroupService)->create([
        'name' => 'Mwayi Club', 'type' => 'CLUB',
        'district_id' => testDistrict()->id, 'epa_id' => testEpa()->id,
    ]);
    $otherChair = (new FarmerService)->create([
        'group_id' => $otherGroup->id, 'full_name' => 'Peter Gondwe', 'national_id' => 'OC000001',
        'phone' => '0999000010', 'gender' => 'M', 'age' => 50, 'household_size' => 4,
        'office_role' => 'CHAIRPERSON', 'validation_status' => 'VALIDATED',
    ]);

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
            'collected_by' => 'GROUP_LEADER',
            'collected_by_farmer_id' => $otherChair->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.collected_by_farmer_id.0', "Peter Gondwe is not in John Phiri's group and cannot collect for them.");

    // The beneficiary named as their own proxy.
    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
            'collected_by' => 'GROUP_LEADER',
            'collected_by_farmer_id' => $ctx['member']->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['collected_by_farmer_id']);

    // GROUP_LEADER with nobody named.
    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
            'collected_by' => 'GROUP_LEADER',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['collected_by_farmer_id']);

    expect(Redemption::count())->toBe(0);
});

it('refuses an unvalidated leader', function () {
    $ctx = partialCtx();
    $ctx['chair']->forceFill(['validation_status' => 'PENDING'])->save();

    actingAs($ctx['dealerUser'], 'sanctum')
        ->postJson('/api/v1/redemptions', [
            'voucher_id' => $ctx['voucher']->id,
            'verification_method' => 'NATIONAL_ID',
            'collected_by' => 'GROUP_LEADER',
            'collected_by_farmer_id' => $ctx['chair']->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.collected_by_farmer_id.0', 'Mary Banda has not been validated and cannot collect for a member.');
});

// ─────────────────────────────────────────────────────────────────────────────
// What the counter sees
// ─────────────────────────────────────────────────────────────────────────────

it('shows each input as collected or outstanding, the transactions, and the leaders on lookup', function () {
    $ctx = partialCtx();
    app(RedemptionService::class)->redeem([
        'voucher_id' => $ctx['voucher']->id,
        'verification_method' => 'NATIONAL_ID',
        'agro_dealer_id' => $ctx['dealer']->id,
        'items' => [itemId($ctx['package'], 'NPK')],
    ]);

    $data = actingAs($ctx['dealerUser'], 'sanctum')
        ->getJson('/api/v1/vouchers/lookup?code='.$ctx['voucher']->voucher_code)
        ->assertOk()
        ->json('data');

    expect($data['status'])->toBe('PARTIALLY_REDEEMED')
        ->and($data['gates']['voucher_active'])->toBeTrue()
        ->and($data['ready_to_redeem'])->toBeTrue()
        ->and($data['package']['allows_partial_redemption'])->toBeTrue()
        ->and($data['package']['outstanding_count'])->toBe(1);

    $items = collect($data['package']['items'])->keyBy('input_name');
    expect($items['NPK']['collected'])->toBeTrue()
        ->and($items['NPK']['collected_at_shop'])->toBe('Kanengo Agro Supplies')
        ->and($items['Urea']['collected'])->toBeFalse();

    expect($data['redemptions'])->toHaveCount(1)
        ->and($data['redemptions'][0]['input_name'])->toBe('NPK')
        ->and($data['redemption']['completes_voucher'])->toBeFalse()
        ->and(collect($data['group_leaders'])->pluck('full_name')->all())->toBe(['Mary Banda']);
});

// ─────────────────────────────────────────────────────────────────────────────
// Retries and frozen packages
// ─────────────────────────────────────────────────────────────────────────────

it('replays a request sent twice under one client_reference instead of handing over twice', function () {
    $ctx = partialCtx();
    $payload = [
        'voucher_id' => $ctx['voucher']->id,
        'verification_method' => 'NATIONAL_ID',
        'items' => [itemId($ctx['package'], 'NPK')],
        'client_reference' => 'handset-1:visit-42',
        'gps_lat' => -13.9626,
        'gps_lng' => 33.7741,
    ];

    $first = actingAs($ctx['dealerUser'], 'sanctum')->postJson('/api/v1/redemptions', $payload)->assertCreated();
    $again = actingAs($ctx['dealerUser'], 'sanctum')->postJson('/api/v1/redemptions', $payload)->assertOk();

    expect($first->json('data.replayed'))->toBeFalse()
        ->and($again->json('data.replayed'))->toBeTrue()
        ->and($again->json('data.redemptions.0.id'))->toBe($first->json('data.redemptions.0.id'))
        ->and(Redemption::count())->toBe(1)
        ->and(OutboxMessage::where('template_code', 'like', 'VOUCHER_%REDEEMED')->count())
        ->toBe(1, 'A replay must not text the farmer a second time.');
});

it('freezes a package\'s inputs once a voucher has been issued against it', function () {
    $ctx = partialCtx();
    $service = new PackageService;
    $package = $ctx['package'];

    $unchanged = [
        'season_id' => $ctx['seasonId'],
        'name' => 'Basal + Top Dressing (renamed)',
        'type' => 'FERTILIZER',
        'items' => [
            ['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50, 'order' => 0],
            ['input_name' => 'Urea', 'unit' => 'kg', 'quantity' => 50, 'order' => 1],
        ],
    ];

    // Same inputs: the rename goes through and the item ids survive, which
    // is what keeps redemption lines pointing at the right bag.
    $before = $package->items->pluck('id')->all();
    $service->update($package, $unchanged);
    expect($package->fresh()->name)->toBe('Basal + Top Dressing (renamed)')
        ->and($package->fresh()->items->pluck('id')->all())->toBe($before);

    // Different inputs: refused.
    expect(fn () => $service->update($package, [...$unchanged, 'items' => [
        ['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 100],
    ]]))->toThrow(ValidationException::class, 'vouchers issued against it');
});
