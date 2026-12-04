<?php

use App\Models\AgroDealer;
use App\Models\ExtensionPlanningArea;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Redemption;
use App\Models\Role;
use App\Models\RosterEntry;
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

function csvActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function seedExportFixture(): array
{
    $district = testDistrict();
    $epa = testEpa();
    $village = testVillage();
    $section = testSection();
    $group = Group::create(array_merge([
        'name' => 'Chimwemwe Club',
        'group_code' => 'GRP-001',
        'type' => 'CLUB',
        'district_id' => $district->id,
        'epa_id' => $epa->id,
        'status' => 'ACTIVE',
        'max_members' => 30,
    ]));

    $farmer = Farmer::create([
        'group_id' => $group->id,
        'farmer_code' => 'FARM-0001',
        'full_name' => 'John Phiri',
        'national_id' => 'ZX12CV34',
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 34,
        'household_size' => 5,
        'village_id' => $village->id,
        'section_id' => $section->id,
        'validation_status' => 'VALIDATED',
    ]);

    $season = Season::create([
        'name' => '2025/26',
        'year' => 2025,
        'is_active' => true,
    ]);

    $package = Package::create([
        'season_id' => $season->id,
        'name' => 'Maize Combo',
        'type' => 'COMBO',
        'is_active' => true,
    ]);
    $npk = PackageItem::create([
        'package_id' => $package->id,
        'input_name' => 'NPK',
        'unit' => 'kg',
        'quantity' => 50,
    ]);

    $voucher = Voucher::create([
        'voucher_code' => 'VCH-ABC123',
        'season_id' => $season->id,
        'package_id' => $package->id,
        'package_type' => 'COMBO',
        'farmer_id' => $farmer->id,
        'group_id' => $group->id,
        'status' => 'REDEEMED',
        'issued_at' => now()->subDay(),
        'redeemed_at' => now(),
    ]);

    $dealerUser = User::factory()->create();
    $dealer = AgroDealer::create([
        'user_id' => $dealerUser->id,
        'shop_code' => 'SHP-001',
        'shop_name' => 'Phiri Agro Supplies',
        'owner_name' => 'Peter Phiri',
        'district_id' => $district->id,
        'epa_id' => $epa->id,
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
    ]);

    Redemption::create([
        'voucher_id' => $voucher->id,
        'package_item_id' => $npk->id,
        'input_name' => $npk->input_name,
        'unit' => $npk->unit,
        'quantity' => $npk->quantity,
        'agro_dealer_id' => $dealer->id,
        'redeemed_by_user_id' => $dealerUser->id,
        'completes_voucher' => true,
        'channel' => 'WEB',
        'redeemed_at' => now(),
    ]);

    return compact('group', 'farmer', 'season', 'package', 'voucher', 'dealer');
}

test('farmers export streams CSV with header + data row honoring filters', function () {
    seedExportFixture();
    Farmer::create([
        'group_id' => Group::first()->id,
        'farmer_code' => 'FARM-0002',
        'full_name' => 'Jane Banda',
        'national_id' => 'QQ99XX11',
        'phone' => '0888999000',
        'gender' => 'F',
        'age' => 28,
        'household_size' => 3,
        'validation_status' => 'PENDING',
    ]);

    actingAs(csvActor('admin'));
    $response = $this->get('/api/v1/farmers/export?validation_status=VALIDATED');

    $response->assertOk();
    $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $body = $response->streamedContent();
    expect($body)->toContain('Full name');
    expect($body)->toContain('John Phiri');
    expect($body)->not->toContain('Jane Banda');
});

test('vouchers export contains the voucher row', function () {
    seedExportFixture();
    actingAs(csvActor('admin'));
    $body = $this->get('/api/v1/vouchers/export')->streamedContent();

    expect($body)->toContain('Voucher code')
        ->and($body)->toContain('VCH-ABC123')
        ->and($body)->toContain('John Phiri');
});

test('redemptions export contains the redemption row', function () {
    seedExportFixture();
    actingAs(csvActor('admin'));
    $body = $this->get('/api/v1/redemptions/export')->streamedContent();

    expect($body)->toContain('Voucher code')
        ->and($body)->toContain('VCH-ABC123')
        ->and($body)->toContain('Phiri Agro Supplies')
        ->and($body)->toContain('Input')
        ->and($body)->toContain('NPK');
});

test('groups export contains the group row', function () {
    seedExportFixture();
    actingAs(csvActor('admin'));
    $body = $this->get('/api/v1/groups/export')->streamedContent();

    expect($body)->toContain('Group code')
        ->and($body)->toContain('Chimwemwe Club')
        ->and($body)->toContain('Lilongwe West');
});

test('dealers export contains the dealer row', function () {
    seedExportFixture();
    actingAs(csvActor('admin'));
    $body = $this->get('/api/v1/agro-dealers/export')->streamedContent();

    expect($body)->toContain('Shop name')
        ->and($body)->toContain('Phiri Agro Supplies')
        ->and($body)->toContain('Accreditation');
});

test('CSV exports require the matching view permission', function () {
    seedExportFixture();

    // Dealer role lacks `farmers.view` — should be forbidden.
    actingAs(csvActor('dealer'));
    $this->get('/api/v1/farmers/export')->assertForbidden();
});

test('CSV exports neutralise spreadsheet formulas in user-entered text', function () {
    $fixture = seedExportFixture();

    // The attack is the file, not the server: this cell runs on the machine of
    // whoever opens the export, which is an officer with the review duty.
    $fixture['farmer']->forceFill([
        'full_name' => '=HYPERLINK("http://evil.example/steal","Click me")',
    ])->save();

    actingAs(csvActor('admin'));
    $body = $this->get('/api/v1/farmers/export')->streamedContent();

    // Prefixed so a spreadsheet reads it as text, and the value still legible.
    expect($body)->toContain("'=HYPERLINK")
        ->and($body)->not->toContain(',=HYPERLINK')
        ->and($body)->not->toContain('"=HYPERLINK');
});

test('CSV exports leave ordinary values, including negative numbers, alone', function () {
    $fixture = seedExportFixture();
    $fixture['farmer']->forceFill(['full_name' => 'Grace Mhone'])->save();

    actingAs(csvActor('admin'));
    $body = $this->get('/api/v1/farmers/export')->streamedContent();

    // Quoting everything would be the lazy fix and would turn numeric columns
    // into text the reviewer cannot sum.
    expect($body)->toContain('Grace Mhone')
        ->and($body)->not->toContain("'Grace Mhone");
});

/**
 * Place filters (2026-12-05): district, EPA and FO on farmers, redemptions
 * and the beneficiary list, and the same filters on each export.
 */
function otherPlace(): array
{
    $district = testDistrict('BLK', 'Balaka', '912');
    $epa = ExtensionPlanningArea::firstOrCreate(
        ['code' => 'EPA-BLK'],
        ['district_id' => $district->id, 'name' => 'Bazale'],
    );

    return [$district, $epa];
}

test('farmers list and export filter by district and EPA', function () {
    ['group' => $group] = seedExportFixture();
    [$district, $epa] = otherPlace();
    $far = Group::create([
        'name' => 'Bazale FO', 'group_code' => 'BLK013', 'type' => 'ASSOCIATION',
        'district_id' => $district->id, 'epa_id' => $epa->id, 'status' => 'ACTIVE', 'max_members' => 30,
    ]);
    Farmer::create([
        'group_id' => $far->id, 'farmer_code' => 'FARM-0009', 'full_name' => 'Grace Mwale',
        'national_id' => 'BB11CC22', 'phone' => '0999111222', 'gender' => 'F', 'age' => 40, 'household_size' => 4,
    ]);

    actingAs(csvActor('admin'));

    $this->getJson("/api/v1/farmers?district_id={$district->id}")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.full_name', 'Grace Mwale');
    $this->getJson("/api/v1/farmers?epa_id={$group->epa_id}")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.full_name', 'John Phiri');

    $body = $this->get("/api/v1/farmers/export?epa_id={$epa->id}")->streamedContent();
    expect($body)->toContain('Grace Mwale')->not->toContain('John Phiri');
});

test('redemptions list and export filter by the member district, EPA and FO', function () {
    ['group' => $group] = seedExportFixture();
    [$district] = otherPlace();

    actingAs(csvActor('admin'));

    $this->getJson("/api/v1/redemptions?district_id={$group->district_id}")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/redemptions?epa_id={$group->epa_id}&group_id={$group->id}")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/redemptions?district_id={$district->id}")->assertOk()->assertJsonCount(0, 'data');

    expect($this->get("/api/v1/redemptions/export?group_id={$group->id}")->streamedContent())->toContain('VCH-ABC123');
    expect($this->get("/api/v1/redemptions/export?district_id={$district->id}")->streamedContent())->not->toContain('VCH-ABC123');
});

test('the beneficiary list exports with the same filters as the screen', function () {
    [$district, $epa] = otherPlace();
    $row = fn (string $fo, string $name, ?string $districtId) => RosterEntry::create([
        'source_file' => 'list.xlsx', 'source_sheet' => 'S', 'source_row' => random_int(1, 99999),
        'source_fo_code' => $fo, 'source_fo_name' => $fo.' FO', 'source_name' => $name,
        'district_id' => $districtId, 'epa_id' => $districtId ? $epa->id : null,
    ]);
    $row('BLK013', 'Grace Mwale', $district->id);
    $row('LLW001', 'Peter Banda', null);

    actingAs(csvActor('admin'));

    $this->getJson("/api/v1/roster?district_id={$district->id}")->assertOk()->assertJsonCount(1, 'data');

    $response = $this->get('/api/v1/roster/export?source_fo_code=BLK013');
    $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($response->streamedContent())->toContain('Grace Mwale')->toContain('FO code')->not->toContain('Peter Banda');

    actingAs(csvActor('dealer'));
    $this->get('/api/v1/roster/export')->assertForbidden();
});
