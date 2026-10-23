<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * What an uploaded file loads.
 *
 * One case for now. The pipeline came from the FISP 2026/27 redemption
 * system, which has eight; the rest are not ported because this programme
 * gets its reference data from `admin-units:sync-from-fisp` and its people
 * from field enrolment, not from spreadsheets.
 *
 * `BeneficiaryRoster` loads PMU's official beneficiary list into the roster
 * staging table. It creates no farmers and issues no vouchers — see the
 * beneficiary_roster migration for why those are separate.
 */
enum ImportType: string
{
    use EnumHelpers;

    case BeneficiaryRoster = 'beneficiary_roster';

    public function label(): string
    {
        return match ($this) {
            self::BeneficiaryRoster => 'Beneficiary roster (PMU list)',
        };
    }

    /**
     * Types with a parser registered. Checked before an upload is accepted,
     * so a new case cannot be offered on screen before it can be run.
     *
     * @return list<self>
     */
    public static function available(): array
    {
        return [self::BeneficiaryRoster];
    }
}
