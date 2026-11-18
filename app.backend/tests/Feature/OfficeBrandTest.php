<?php

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BrandService;
use App\Services\PermissionsService;
use App\Services\TenantService;
use App\Support\PermissionsCatalog;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

/**
 * Each office's own look (2026-11-19): donors want their name on what they
 * fund, on every page, PDF and email.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();
    Storage::fake(BrandService::DISK);
});

function brIlsa(): Tenant
{
    return Tenant::query()->where('code', 'ilsa')->first()
        ?? app(TenantService::class)->create('ilsa', 'ILSA');
}

function brUser(string $tenantId, string $role): User
{
    return Tenancy::runAs($tenantId, function () use ($role): User {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    });
}

it('keeps today\'s look for IFAD when nothing is set', function () {
    $brand = app(BrandService::class)->forOffice(Tenant::query()->find(Tenant::FOUNDING_ID));

    expect($brand['programme_line'])->toBe('Ministry of Agriculture · SAPP II · IFAD')
        ->and($brand['primary_color'])->toBe('#006eb6')
        ->and($brand['has_donor_logo'])->toBeFalse();
});

it('shows SAPP II alone before an office is chosen', function () {
    Tenancy::forget();

    expect(app(BrandService::class)->current()['programme_line'])->toBe('Ministry of Agriculture · SAPP II');
});

it('lets an office admin set the brand, and sends it with the sign-in', function () {
    $admin = brUser(brIlsa()->id, 'admin');

    actingAs($admin)->putJson('/api/v1/office/brand', [
        'programme_line' => 'Ministry of Agriculture · SAPP II · ILSA',
        'donor_name' => 'European Union',
        'primary_color' => '#003399',
        'accent_color' => '#FFCC00',
    ])->assertOk()->assertJsonPath('data.brand.primary_color', '#003399');

    actingAs($admin)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.office.brand.donor_name', 'European Union')
        ->assertJsonPath('data.office.brand.programme_line', 'Ministry of Agriculture · SAPP II · ILSA');

    // IFAD is untouched.
    expect(app(BrandService::class)->forOffice(Tenant::query()->find(Tenant::FOUNDING_ID))['primary_color'])->toBe('#006eb6');
});

it('refuses a colour that is not a plain hex colour', function () {
    $admin = brUser(brIlsa()->id, 'admin');

    actingAs($admin)->putJson('/api/v1/office/brand', ['primary_color' => 'red; background:url(x)'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('primary_color');
});

it('lets only those allowed change the brand', function () {
    $officer = brUser(brIlsa()->id, 'officer');

    actingAs($officer)->getJson('/api/v1/office/brand')->assertOk();
    actingAs($officer)->putJson('/api/v1/office/brand', ['donor_name' => 'Somebody'])->assertForbidden();
    actingAs($officer)->postJson('/api/v1/office/brand/logo', ['logo' => UploadedFile::fake()->image('x.png')])->assertForbidden();
});

it('keeps the donor logo and serves it to anyone, like a letterhead', function () {
    $admin = brUser(brIlsa()->id, 'admin');

    $url = actingAs($admin)->postJson('/api/v1/office/brand/logo', [
        'logo' => UploadedFile::fake()->image('eu-flag.png', 300, 200),
    ])->assertOk()->json('data.brand.donor_logo_url');

    expect($url)->toContain('/api/v1/brand/ilsa/donor-logo');

    auth()->forgetGuards();
    $this->get('/api/v1/brand/ilsa/donor-logo')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->get('/api/v1/brand/ifad/donor-logo')->assertNotFound();
});

it('refuses an SVG logo, which could carry a script', function () {
    $admin = brUser(brIlsa()->id, 'admin');

    actingAs($admin)->postJson('/api/v1/office/brand/logo', [
        'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    ])->assertUnprocessable();
});

it('puts the office on the PDF header, with the donor logo inline', function () {
    $ilsa = brIlsa();
    $brands = app(BrandService::class);
    $brands->update($ilsa, ['donor_name' => 'European Union', 'primary_color' => '#003399']);
    $brands->storeLogo($ilsa, UploadedFile::fake()->image('eu-flag.png', 300, 200));

    $html = Tenancy::runAs($ilsa->id, fn () => view('reports._layout', [
        'meta' => ['generated_at' => 'now', 'generated_by' => 'test'],
    ])->render());

    expect($html)->toContain('Ministry of Agriculture · SAPP II · ILSA')
        ->toContain('European Union e-Voucher Programme')
        ->toContain('background: #003399')
        ->toContain('src="data:image/png;base64,')
        ->not->toContain('SAPP II · IFAD');
});

it('sets the brand from the command line', function () {
    $file = tempnam(sys_get_temp_dir(), 'logo').'.png';
    imagepng(imagecreatetruecolor(30, 20), $file);
    brIlsa();

    $this->artisan('offices:brand', [
        'office' => 'ilsa',
        '--logo' => $file,
        '--donor' => 'European Union',
        '--primary' => '#003399',
    ])->assertSuccessful();

    $brand = app(BrandService::class)->forOffice(brIlsa()->fresh());
    expect($brand['donor_name'])->toBe('European Union')
        ->and($brand['has_donor_logo'])->toBeTrue();

    @unlink($file);
});
