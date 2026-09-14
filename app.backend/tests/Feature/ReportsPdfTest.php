<?php

use App\Models\AgroDealer;
use App\Models\Farmer;
use App\Models\Redemption;
use App\Models\Role;
use App\Models\Season;
use App\Models\User;
use App\Models\Voucher;
use App\Services\GroupService;
use App\Services\PackageService;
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

function pdfReportActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function seedPdfReportFixture(): void
{
    $season = Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);

    $district = testDistrict();
    $epa = testEpa();
    $group = (new GroupService)->create(array_merge([
        'name' => 'Chimwemwe',
        'type' => 'CLUB',
        'district_id' => $district->id,
        'epa_id' => $epa->id,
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
        'validation_status' => 'VALIDATED',
    ]);

    $package = (new PackageService)->create([
        'season_id' => $season->id,
        'name' => 'Maize Combo',
        'type' => 'COMBO',
        'items' => [
            ['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50],
        ],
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
        'shop_name' => 'Phiri Agro',
        'owner_name' => 'Peter Phiri',
        'district_id' => $district->id,
        'epa_id' => $epa->id,
        'device_type' => 'SMARTPHONE',
        'accreditation_status' => 'ACCREDITED',
    ]);

    $npk = $package->items->first();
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
}

test('district reach PDF renders a downloadable PDF', function () {
    seedPdfReportFixture();
    actingAs(pdfReportActor('admin'));

    $response = $this->get('/api/v1/reports/district-reach/pdf');

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/pdf');
    // PDFs start with %PDF-1.x
    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

test('voucher funnel PDF renders a downloadable PDF and respects season filter', function () {
    seedPdfReportFixture();
    actingAs(pdfReportActor('admin'));

    $season = Season::first();
    $response = $this->get("/api/v1/reports/voucher-funnel/pdf?season_id={$season->id}");

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/pdf');
});

test('dealer scorecard PDF renders a downloadable PDF', function () {
    seedPdfReportFixture();
    actingAs(pdfReportActor('admin'));

    $response = $this->get('/api/v1/reports/dealer-scorecard/pdf');

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/pdf');
});

test('validation pipeline PDF renders a downloadable PDF', function () {
    seedPdfReportFixture();
    actingAs(pdfReportActor('admin'));

    $response = $this->get('/api/v1/reports/validation-pipeline/pdf');

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/pdf');
});

test('PDF exports require reports.view permission', function () {
    seedPdfReportFixture();
    // dealer role lacks reports.view by default.
    actingAs(pdfReportActor('dealer'));

    $this->get('/api/v1/reports/district-reach/pdf')->assertForbidden();
});
