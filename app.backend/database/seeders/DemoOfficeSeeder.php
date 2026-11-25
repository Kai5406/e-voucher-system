<?php

namespace Database\Seeders;

use App\Enums\RosterMatchMethod;
use App\Enums\VerificationPolicy;
use App\Enums\VoucherCodeFormat;
use App\Models\AgroDealer;
use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\RosterEntry;
use App\Models\Season;
use App\Models\Section;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherPin;
use App\Services\FarmerService;
use App\Services\FoGroupService;
use App\Services\PackageService;
use App\Services\RosterMatchService;
use App\Services\SeasonService;
use App\Services\SettingsService;
use App\Services\TenantService;
use App\Services\VoucherNumberService;
use App\Services\VoucherService;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * A demo office shaped like IFAD, for showing the counter without touching
 * real beneficiaries.
 *
 * Usage:  php artisan db:seed --class=DemoOfficeSeeder --force
 *
 * Builds office `demo` ("IFAD Demo"): IFAD's season and packages, PMU-style
 * shared serials (two pairs and one single, all with vouchers and known
 * PINs), one pair still unverified for the field app, and one accredited
 * shop. Every IFAD admin becomes an admin here too. Nobody has fingers on
 * file: presenters enrol their own at the fingerprint desk.
 *
 * Phones are blank on purpose. No demo SMS can reach a stranger.
 *
 * Safe to run again: nothing already there is created twice. Each run sets
 * fresh PINs and prints them.
 */
class DemoOfficeSeeder extends Seeder
{
    public const CODE = Tenant::DEMO_CODE;

    private const FILE = 'demo-office';

    /** The package the demo issues: NPK, Urea and maize seed in one. */
    public const DEMO_PACKAGE = 'Demo Pack: NPK, Urea, Maize Seed';

    /**
     * [FO code, FO name, serial, name, gender, national ID, gets a voucher now].
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: bool}>
     */
    private const LINES = [
        ['DEMO01', 'Tigwirane Demo Club', 'DEMO01-0001', 'Demo Chisomo Banda', 'F', 'DM000011', true],
        ['DEMO01', 'Tigwirane Demo Club', 'DEMO01-0001', 'Demo Yamikani Phiri', 'M', 'DM000012', true],
        ['DEMO01', 'Tigwirane Demo Club', 'DEMO01-0002', 'Demo Thoko Mwale', 'F', 'DM000021', true],
        ['DEMO01', 'Tigwirane Demo Club', 'DEMO01-0002', 'Demo Kondwani Zulu', 'M', 'DM000022', true],
        ['DEMO01', 'Tigwirane Demo Club', 'DEMO01-0003', 'Demo Grace Kachale', 'F', 'DM000031', true],
        ['DEMO02', 'Mgwirizano Demo Club', 'DEMO02-0001', 'Demo Pemphero Nkhoma', 'F', 'DM000041', false],
        ['DEMO02', 'Mgwirizano Demo Club', 'DEMO02-0001', 'Demo Mphatso Gondwe', 'M', 'DM000042', false],
    ];

    /** @var array<string, string> voucher code => PIN, for the run's report */
    public array $pins = [];

    public function run(): void
    {
        $office = $this->office();

        Tenancy::runAs($office->id, function (): void {
            $admin = User::query()->inCurrentOffice()->role('admin')->orderBy('created_at')->first();

            $settings = app(SettingsService::class);
            $settings->setVoucherCodeFormat(VoucherCodeFormat::PROVIDED, $admin, 'Demo office.');
            $settings->setPinRequired(true, $admin, 'Demo office.');
            $settings->setPairsTogether(true, $admin, 'Demo office.');
            $settings->setVerificationPolicy(VerificationPolicy::SECOND_FACTOR, $admin, 'Demo office.');
            // Nothing is sent with the log driver, so the room reads PINs off the SMS log.
            $settings->setShowPinsInLog(true, $admin, 'Demo office.');

            $combo = $this->packages();
            [$districtId, $epaId, $sectionId] = $this->place();

            $this->roster($districtId, $epaId, $sectionId);
            app(FoGroupService::class)->ensureForRoster();
            app(VoucherNumberService::class)->generateForFo('DEMO01', dryRun: false, actor: $admin);
            app(VoucherNumberService::class)->generateForFo('DEMO02', dryRun: false, actor: $admin);

            $this->shop($districtId, $epaId, $admin);
            $this->farmersAndVouchers($combo, $sectionId, $admin);
        });

        foreach ($this->pins as $code => $pin) {
            $this->command?->line("{$code}  PIN {$pin}");
        }
        $this->command?->info("Demo office ready: {$office->name} ({$office->code}).");
    }

    private function office(): Tenant
    {
        $office = Tenant::query()->where('code', self::CODE)->first()
            ?? app(TenantService::class)->create(self::CODE, 'IFAD Demo', [
                'programme_line' => 'Ministry of Agriculture · SAPP II · DEMO (not real data)',
                'donor_name' => 'IFAD',
            ]);

        $ifad = Tenant::query()->whereKey(Tenant::FOUNDING_ID)->first();
        if ($ifad !== null) {
            $admins = Tenancy::runAs($ifad->id, fn () => User::query()->inCurrentOffice()->role('admin')->get());
            foreach ($admins as $user) {
                app(TenantService::class)->addUser($office, $user, ['admin']);
            }
        }

        return $office;
    }

    /** IFAD's season and packages, copied by name, so the demo looks the same. */
    private function packages(): Package
    {
        $source = Tenancy::runAs(Tenant::FOUNDING_ID, fn () => Season::query()
            ->where('is_active', true)->with('packages.items')->first());

        $season = Season::query()->where('name', $source?->name ?? '2025/26')->first()
            ?? app(SeasonService::class)->create([
                'name' => $source?->name ?? '2025/26',
                'year' => $source?->year ?? 2025,
                'starts_at' => $source?->starts_at ?? '2025-10-01',
                'ends_at' => $source?->ends_at ?? '2026-09-30',
                'is_active' => true,
            ]);

        $templates = $source?->packages->where('is_active', true) ?? collect();
        if ($templates->isEmpty()) {
            $templates = collect([(object) [
                'name' => 'Maize Starter Combo', 'type' => 'COMBO', 'covers' => ['FERTILIZER', 'SEEDS'],
                'items' => collect([
                    (object) ['input_name' => 'NPK 23-21-0+4S', 'unit' => 'kg', 'quantity' => 50],
                    (object) ['input_name' => 'Hybrid Maize Seed', 'unit' => 'kg', 'quantity' => 5],
                ]),
            ]]);
        }

        foreach ($templates as $template) {
            if ($season->packages()->where('name', $template->name)->exists()) {
                continue;
            }

            $data = [
                'season_id' => $season->id,
                'name' => $template->name,
                'type' => $template->type,
                'is_active' => true,
                'items' => $template->items->map(fn ($item) => [
                    'input_name' => $item->input_name,
                    'unit' => $item->unit,
                    'quantity' => (float) $item->quantity,
                ])->values()->all(),
            ];
            if ($template->type === 'COMBO') {
                $data['covers'] = $template instanceof Package
                    ? collect(Package::AXES)->filter(fn ($axis) => (bool) $template->{Package::coverageColumn($axis)})->values()->all()
                    : $template->covers;
            }

            app(PackageService::class)->create($data);
        }

        if (! $season->packages()->where('name', self::DEMO_PACKAGE)->exists()) {
            app(PackageService::class)->create([
                'season_id' => $season->id,
                'name' => self::DEMO_PACKAGE,
                'type' => 'COMBO',
                'covers' => ['FERTILIZER', 'SEEDS'],
                'is_active' => true,
                'items' => [
                    ['input_name' => 'NPK 23-21-0+4S', 'unit' => 'kg', 'quantity' => 50],
                    ['input_name' => 'Urea', 'unit' => 'kg', 'quantity' => 50],
                    ['input_name' => 'Hybrid Maize Seed', 'unit' => 'kg', 'quantity' => 10],
                ],
            ]);
        }

        return $season->packages()->where('name', 'Maize Starter Combo')->first()
            ?? $season->packages()->where('type', 'COMBO')->first()
            ?? $season->packages()->firstOrFail();
    }

    /**
     * Balaka, its first EPA and section: a real IFAD district.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    private function place(): array
    {
        $districtId = District::query()->where('code', 'BLK')->value('id')
            ?? District::query()->orderBy('code')->value('id');
        $epaId = ExtensionPlanningArea::query()->where('district_id', $districtId)->orderBy('code')->value('id');
        $sectionId = $epaId === null ? null
            : Section::query()->where('epa_id', $epaId)->orderBy('code')->value('id');

        return [$districtId, $epaId, $sectionId];
    }

    private function roster(?string $districtId, ?string $epaId, ?string $sectionId): void
    {
        $district = District::query()->find($districtId);
        $epa = ExtensionPlanningArea::query()->find($epaId);
        $section = Section::query()->find($sectionId);

        foreach (self::LINES as $row => [$foCode, $foName, $serial, $name, $gender, $nid]) {
            RosterEntry::query()->firstOrCreate(
                ['source_file' => self::FILE, 'source_sheet' => 'Demo', 'source_row' => $row + 2],
                [
                    'source_district' => $district?->name,
                    'source_epa' => $epa?->name,
                    'source_section' => $section?->name,
                    'source_fo_code' => $foCode,
                    'source_fo_name' => $foName,
                    'source_serial' => $serial,
                    'source_name' => $name,
                    'source_gender' => $gender === 'F' ? 'Female' : 'Male',
                    'source_national_id' => $nid,
                    'search_name' => strtoupper($name),
                    'search_national_id' => $nid,
                    'national_id_well_formed' => true,
                    'gender' => $gender,
                    'district_id' => $districtId,
                    'epa_id' => $epaId,
                    'section_id' => $sectionId,
                ],
            );
        }
    }

    private function shop(?string $districtId, ?string $epaId, ?User $admin): void
    {
        AgroDealer::query()->firstOrCreate(
            ['shop_code' => 'DEMO-SHOP-01'],
            [
                'shop_name' => 'Demo Agro Shop',
                'owner_name' => 'Demo Dealer',
                'district_id' => $districtId,
                'epa_id' => $epaId,
                'device_type' => 'SMARTPHONE',
                'accreditation_status' => 'ACCREDITED',
                'registered_by_id' => $admin?->getKey(),
            ],
        );
    }

    private function farmersAndVouchers(Package $package, ?string $sectionId, ?User $admin): void
    {
        foreach (self::LINES as [$foCode, , , $name, $gender, $nid, $withVoucher]) {
            if (! $withVoucher) {
                continue;
            }

            $line = RosterEntry::query()->where('source_file', self::FILE)->where('source_national_id', $nid)->firstOrFail();
            $group = Group::query()->where('group_code', $foCode)->firstOrFail();

            $farmer = Farmer::query()->where('national_id', $nid)->first()
                ?? app(FarmerService::class)->create([
                    'group_id' => $group->id,
                    'full_name' => $name,
                    'national_id' => $nid,
                    // Blank: a demo SMS must never reach a real number.
                    'phone' => '',
                    'gender' => $gender,
                    'age' => 35,
                    'household_size' => 5,
                    'section_id' => $sectionId,
                    'validation_status' => 'VALIDATED',
                ], $admin);

            if ($line->farmer_id === null) {
                app(RosterMatchService::class)->bind($line, $farmer, RosterMatchMethod::MANUAL, $admin, 'Demo office: made by the demo seeder.');
            }

            $voucher = Voucher::query()->where('farmer_id', $farmer->id)->first()
                ?? app(VoucherService::class)->allocate(['farmer_id' => $farmer->id, 'package_id' => $package->id], $admin);

            $this->setKnownPin($voucher);
        }
    }

    /**
     * A PIN the presenter can read off the run's report. The real one went to
     * a blank phone, so nobody has it. Every run sets a fresh one and clears
     * any lock, so a rehearsal never leaves the demo stuck.
     */
    private function setKnownPin(Voucher $voucher): void
    {
        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        VoucherPin::query()->updateOrCreate(['voucher_id' => $voucher->id], [
            'pin_hash' => Hash::make($pin),
            'issued_at' => now(),
            'issued_by_id' => null,
            'reason' => 'demo',
            'failed_attempts' => 0,
            'last_failed_at' => null,
            'locked_until' => null,
        ]);

        $this->pins[$voucher->voucher_code] = $pin;
    }
}
