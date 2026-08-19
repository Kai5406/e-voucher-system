<?php

namespace Database\Seeders;

use App\Models\AgroDealer;
use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Role;
use App\Models\Season;
use App\Models\Section;
use App\Models\User;
use App\Models\Village;
use App\Models\Voucher;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\RedemptionService;
use App\Services\SeasonService;
use App\Services\VoucherService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Demo data for the SAPP II e-voucher system. Idempotent — safe to re-run.
 *
 * Usage:  php artisan db:seed --class=DemoDataSeeder
 *
 * Seeds officer / dealer / M&E user accounts (password: "password"), an active
 * season with three packages, farmer groups across the SAPP II districts, a
 * dozen farmers in mixed validation states, two agro-dealers, sample vouchers
 * (issued / redeemed / cancelled), and a couple of completed redemptions.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->call(PermissionsSeeder::class);
        $this->call(AdminUnitsSeeder::class);

        $admin = $this->ensureUser('System Admin', 'admin@e-voucher.gov.mw', 'admin');
        $officer = $this->ensureUser('Linda Mhone', 'officer@e-voucher.gov.mw', 'officer');
        $dealerUser = $this->ensureUser('Patrick Banda', 'dealer@e-voucher.gov.mw', 'dealer');
        $this->ensureUser('Grace Tembo', 'mne@e-voucher.gov.mw', 'mne');

        $seasonService = new SeasonService;
        $season = Season::firstWhere('name', '2025/26') ?? $seasonService->create([
            'name' => '2025/26',
            'year' => 2025,
            'starts_at' => '2025-10-01',
            'ends_at' => '2026-09-30',
            'is_active' => true,
        ]);

        $packageService = new PackageService;
        $fertilizerPkg = $season->packages()->where('type', 'FERTILIZER')->first()
            ?? $packageService->create([
                'season_id' => $season->id,
                'name' => 'NPK Fertilizer Pack',
                'type' => 'FERTILIZER',
                'is_active' => true,
                'items' => [
                    ['input_name' => 'NPK 23-21-0+4S', 'unit' => 'kg', 'quantity' => 50],
                    ['input_name' => 'Urea', 'unit' => 'kg', 'quantity' => 50],
                ],
            ]);
        $seedsPkg = $season->packages()->where('type', 'SEEDS')->first()
            ?? $packageService->create([
                'season_id' => $season->id,
                'name' => 'Hybrid Maize Seed Pack',
                'type' => 'SEEDS',
                'is_active' => true,
                'items' => [
                    ['input_name' => 'Hybrid Maize Seed', 'unit' => 'kg', 'quantity' => 10],
                ],
            ]);
        $comboPkg = $season->packages()->where('type', 'COMBO')->first()
            ?? $packageService->create([
                'season_id' => $season->id,
                'name' => 'Maize Starter Combo',
                'type' => 'COMBO',
                'is_active' => true,
                'items' => [
                    ['input_name' => 'NPK 23-21-0+4S', 'unit' => 'kg', 'quantity' => 50],
                    ['input_name' => 'Hybrid Maize Seed', 'unit' => 'kg', 'quantity' => 5],
                ],
            ]);

        // Districts come from AdminUnitsSeeder above — 7 agricultural
        // districts (BLK, LLE, LLW, DAE, DAW, MZN, MZS). Each demo group
        // is anchored to its first EPA; each demo farmer gets the full
        // chain (TA → GVH → Village + a section the pivot serves).
        $districtByCode = District::query()->pluck('id', 'code');
        $pickedLocations = $this->pickDemoLocations($districtByCode);

        $groupService = new GroupService;
        // Each row: [name, type, district code,
        //            chair (n/id/phone), secretary (n/id/phone), treasurer (n/id/phone)]
        $groupSpecs = [
            ['Chimwemwe Club', 'CLUB', 'LLW',
                'Mary Banda', 'AB12CD34', '0999000111',
                'Grace Phiri', 'AB12CD35', '0999000112',
                'James Mhone', 'AB12CD36', '0999000113'],
            ['Tiyeni Cooperative', 'COOP', 'LLE',
                'Peter Phiri', 'MN56OP78', '0888123456',
                'Sarah Nkhoma', 'MN56OP79', '0888123457',
                'Daniel Banda', 'MN56OP80', '0888123458'],
            ['Mphunzitsi Club', 'CLUB', 'DAW',
                'James Chirwa', 'PL98YT76', '0998765432',
                'Ruth Tembo', 'PL98YT77', '0998765433',
                'Samuel Phiri', 'PL98YT78', '0998765434'],
            ['Pamodzi Cooperative', 'COOP', 'BLK',
                'Esther Nkhoma', 'XR45TT11', '0992223344',
                'Margaret Banda', 'XR45TT12', '0992223345',
                'Joseph Phiri', 'XR45TT13', '0992223346'],
            ['Kufunda Club', 'CLUB', 'MZN',
                'Chimwemwe Nyirenda', 'LQ77NN22', '0993334455',
                'Janet Mwale', 'LQ77NN23', '0993334456',
                'Stephen Chirwa', 'LQ77NN24', '0993334457'],
        ];
        $groups = [];
        foreach ($groupSpecs as [
            $name, $type, $districtCode,
            $chairName, $chairNid, $chairPhone,
            $secName, $secNid, $secPhone,
            $treasName, $treasNid, $treasPhone,
        ]) {
            $existing = Group::where('name', $name)->first();
            $loc = $pickedLocations[$districtCode] ?? [];
            $groups[] = $existing ?? $groupService->create([
                'name' => $name, 'type' => $type,
                'district_id' => $districtByCode->get($districtCode),
                'epa_id' => $loc['epa_id'] ?? null,
                'chairperson_name' => $chairName, 'chairperson_national_id' => $chairNid, 'chairperson_phone' => $chairPhone,
                'secretary_name' => $secName, 'secretary_national_id' => $secNid, 'secretary_phone' => $secPhone,
                'treasurer_name' => $treasName, 'treasurer_national_id' => $treasNid, 'treasurer_phone' => $treasPhone,
            ], $admin);
        }

        $farmerService = new FarmerService;
        $farmerSpecs = [
            ['John Phiri', 'ZX12CV34', '0888100001', 'M', 34, 5, 'VALIDATED', 0],
            ['Mary Banda', 'ZX12CV35', '0888100002', 'F', 41, 7, 'VALIDATED', 0],
            ['Joseph Mwale', 'ZX12CV36', '0888100003', 'M', 29, 4, 'PENDING', 0],
            ['Agnes Phiri', 'ZX12CV37', '0888100004', 'F', 38, 6, 'VALIDATED', 1],
            ['Henry Banda', 'ZX12CV38', '0888100005', 'M', 52, 8, 'VALIDATED', 1],
            ['Patricia Mhone', 'ZX12CV39', '0888100006', 'F', 45, 5, 'REJECTED', 1],
            ['Daniel Chirwa', 'ZX12CV40', '0888100007', 'M', 31, 3, 'VALIDATED', 2],
            ['Linda Nyasulu', 'ZX12CV41', '0888100008', 'F', 28, 4, 'PENDING', 2],
            ['Esther Kachali', 'ZX12CV42', '0888100009', 'F', 47, 9, 'VALIDATED', 3],
            ['Robert Nkhoma', 'ZX12CV43', '0888100010', 'M', 36, 5, 'VALIDATED', 3],
            ['Florence Gondwe', 'ZX12CV44', '0888100011', 'F', 33, 4, 'VALIDATED', 4],
            ['Wilson Nyirenda', 'ZX12CV45', '0888100012', 'M', 55, 7, 'VALIDATED', 4],
        ];
        $farmers = [];
        foreach ($farmerSpecs as [$n, $nid, $ph, $g, $age, $hh, $vs, $gi]) {
            $existing = Farmer::where('national_id', $nid)->first();
            // Pull the group's district code back so we can hand the
            // farmer the same admin chain we picked above.
            $group = $groups[$gi];
            $districtCode = $districtByCode->search($group->district_id);
            $loc = $districtCode !== false ? ($pickedLocations[$districtCode] ?? []) : [];
            $farmers[] = $existing ?? $farmerService->create([
                'group_id' => $group->id, 'full_name' => $n, 'national_id' => $nid,
                'ta_id' => $loc['ta_id'] ?? null,
                'gvh_id' => $loc['gvh_id'] ?? null,
                'village_id' => $loc['village_id'] ?? null,
                'section_id' => $loc['section_id'] ?? null,
                'phone' => $ph, 'gender' => $g, 'age' => $age, 'household_size' => $hh,
                'validation_status' => $vs,
            ], $officer);
        }

        $dealerSpecs = [
            ['Lilongwe Agri Supplies', 'Patrick Banda', 'LLW', 'SMARTPHONE', 'ACCREDITED', $dealerUser->id],
            ['Dowa Farm Shop', 'Peter Mphande', 'DAW', 'SMARTPHONE', 'ACCREDITED', null],
        ];
        $dealers = [];
        foreach ($dealerSpecs as $i => [$shop, $owner, $districtCode, $device, $acc, $userId]) {
            $existing = AgroDealer::where('shop_name', $shop)->first();
            if ($existing) {
                $dealers[] = $existing;

                continue;
            }
            $loc = $pickedLocations[$districtCode] ?? [];
            $dealers[] = AgroDealer::create([
                'shop_code' => 'AD-DEMO'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                'shop_name' => $shop, 'owner_name' => $owner,
                'district_id' => $districtByCode->get($districtCode),
                'epa_id' => $loc['epa_id'] ?? null,
                'device_type' => $device, 'accreditation_status' => $acc, 'user_id' => $userId,
                'registered_by_id' => $admin->id,
            ]);
        }

        $voucherService = app(VoucherService::class);
        $validatedFarmers = collect($farmers)->where('validation_status', 'VALIDATED')->values();
        $packages = [$fertilizerPkg, $seedsPkg, $comboPkg];
        $vouchers = [];
        foreach ($validatedFarmers as $i => $farmer) {
            $pkg = $packages[$i % count($packages)];
            $existing = Voucher::where('farmer_id', $farmer->id)->where('package_id', $pkg->id)->first();
            $vouchers[] = $existing ?? $voucherService->allocate(
                ['farmer_id' => $farmer->id, 'package_id' => $pkg->id],
                $admin,
            );
        }

        $redemptionService = app(RedemptionService::class);
        $issued = collect($vouchers)->where('status', 'ISSUED')->values();
        foreach ($issued->take(2) as $voucher) {
            $redemptionService->redeem(
                ['voucher_id' => $voucher->id, 'agro_dealer_id' => $dealers[0]->id, 'channel' => 'WEB'],
                $dealerUser,
            );
        }

        if ($issued->count() > 2) {
            $voucherService->cancel($issued->skip(2)->first());
        }

        $this->command?->info('Demo data seeded. Users: admin@/officer@/dealer@/mne@ e-voucher.gov.mw (password).');
    }

    private function ensureUser(string $name, string $email, string $role): User
    {
        $userType = $role === 'dealer' ? User::TYPE_DEALER : User::TYPE_INTERNAL;
        $user = User::firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => 'password', 'user_type' => $userType],
        );
        // Existing demo rows may have been created before the user_type
        // column landed — bring them in line so the type matches the seeded role.
        if ($user->user_type !== $userType) {
            $user->user_type = $userType;
            $user->save();
        }
        $user->syncRoles([$role]);

        return $user;
    }

    /**
     * Pick a deterministic admin-unit tuple per district for demo data.
     *  - `epa_id`     : first EPA of the district (anchor for the group)
     *  - `village_id` : first village under the district's first TA/GVH
     *  - `ta_id`      : that village's GVH's TA
     *  - `gvh_id`     : that village's GVH
     *  - `section_id` : first section serving the village via pivot, falling
     *                   back to the first section of the district's first EPA
     *                   (~85% of villages have no pivot row).
     *
     * @param  Collection<string,string>  $districtByCode
     * @return array<string, array{
     *     epa_id: ?string, ta_id: ?string, gvh_id: ?string,
     *     village_id: ?string, section_id: ?string
     * }>
     */
    private function pickDemoLocations($districtByCode): array
    {
        $out = [];

        foreach ($districtByCode as $code => $districtId) {
            $epaId = ExtensionPlanningArea::query()
                ->where('district_id', $districtId)
                ->orderBy('code')
                ->value('id');

            // Smallest-code village in the chain — deterministic, traceable.
            $village = Village::query()
                ->with('groupVillageHead.traditionalAuthority')
                ->whereHas('groupVillageHead.traditionalAuthority', function ($q) use ($districtId) {
                    $q->where('district_id', $districtId);
                })
                ->orderBy('code')
                ->first();

            $sectionId = null;
            if ($village !== null) {
                $sectionId = $village->sections()->orderBy('sections.code')->value('sections.id');
                if ($sectionId === null && $epaId !== null) {
                    // Fall back to district's first EPA's first section.
                    $sectionId = Section::query()
                        ->where('epa_id', $epaId)
                        ->orderBy('code')
                        ->value('id');
                }
            }

            $out[$code] = [
                'epa_id' => $epaId,
                'ta_id' => $village?->groupVillageHead?->traditionalAuthority?->id,
                'gvh_id' => $village?->groupVillageHead?->id,
                'village_id' => $village?->id,
                'section_id' => $sectionId,
            ];
        }

        return $out;
    }
}
