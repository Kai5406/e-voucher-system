<?php

namespace Database\Seeders;

use App\Models\AgroDealer;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * What this season actually looks like, as agreed with SAPP II PMU — as
 * opposed to DemoDataSeeder, which invents a plausible world for a demo.
 *
 * Idempotent: every row is found-or-created by its stable code, so it is safe
 * to run again after PMU sends the next batch of detail.
 *
 * Known so far:
 *  - One agro-dealer nationally: the Smallholder Farmers Fertilizer Revolving
 *    Fund of Malawi. It has no single district; its marketing points (which
 *    will each sit at a district + EPA) are still to come from PMU, and are
 *    expected to land as further dealer rows under the same fund.
 *  - Two districts this season, Mzimba South and Balaka. Both, and their
 *    named EPAs, are already present in the admin-units seed — nothing to add
 *    here until the sections and marketing points arrive.
 */
class ProgrammeSeeder extends Seeder
{
    public const SFFRFM_CODE = 'SFFRFM';

    public function run(): void
    {
        $admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'admin'))->first();

        $sffrfm = AgroDealer::query()->firstOrCreate(
            ['shop_code' => self::SFFRFM_CODE],
            [
                'shop_name' => 'Smallholder Farmers Fertilizer Revolving Fund of Malawi (SFFRFM)',
                'owner_name' => 'SFFRFM',
                // Deliberately no district or EPA: the fund is national. Its
                // marketing points carry the locations when PMU provides them.
                'district_id' => null,
                'epa_id' => null,
                'device_type' => 'SMARTPHONE',
                'accreditation_status' => 'ACCREDITED',
                'registered_by_id' => $admin?->id,
            ],
        );

        $this->command?->info(
            $sffrfm->wasRecentlyCreated
                ? 'Programme: SFFRFM created as the season\'s agro-dealer.'
                : 'Programme: SFFRFM already present.'
        );
    }
}
