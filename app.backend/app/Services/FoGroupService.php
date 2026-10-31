<?php

namespace App\Services;

use App\Models\Group;
use App\Models\RosterEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One group per farmer organisation on PMU's list.
 *
 * Field work since 2026-10-31 is verification of PMU's list, not fresh
 * registration. A farmer still belongs to a group - vouchers, sheets and the
 * counter all hang off one - but the officer no longer invents the group in
 * the field. The FO on the list IS the group, so it is made here, from the
 * list, once, and the handset downloads it.
 *
 * Idempotent: an FO whose group already exists is left alone (its name is
 * refreshed if PMU corrected it), so this runs after every committed roster
 * import and from `roster:fo-groups` without ever making a second group.
 */
class FoGroupService
{
    /**
     * FOs hold 6 to 1,708 members on PMU's list, and a person verified in the
     * field who is not on the list joins the FO too. The 25-member cap is
     * for the small clubs officers used to form by hand; it means nothing for
     * an FO, so the cap is set out of reach (`max_members` is a smallint).
     */
    public const FO_MAX_MEMBERS = 32000;

    /**
     * @return array{created: int, existing: int}
     */
    public function ensureForRoster(): array
    {
        $created = 0;
        $existing = 0;

        foreach ($this->fos() as $fo) {
            $group = Group::query()->where('group_code', $fo->fo_code)->first();

            if ($group !== null) {
                $existing++;
                if ($fo->fo_name && $group->name !== $fo->fo_name) {
                    $group->forceFill(['name' => $fo->fo_name])->save();
                }

                continue;
            }

            $group = Group::query()->forceCreate([
                'group_code' => $fo->fo_code,
                'name' => $fo->fo_name ?: $fo->fo_code,
                'type' => 'ASSOCIATION',
                'district_id' => $fo->district_id,
                'epa_id' => $fo->epa_id,
                'status' => 'ACTIVE',
                'max_members' => self::FO_MAX_MEMBERS,
                // From the official list, so nobody has to validate it again.
                'validation_status' => 'VALIDATED',
                'validated_at' => now(),
                'validation_note' => 'Farmer organisation on PMU\'s beneficiary list.',
            ]);

            Auditor::log('group.created_from_roster', $group, [
                'fo_code' => $fo->fo_code,
                'members_on_list' => (int) $fo->members,
            ]);

            $created++;
        }

        return ['created' => $created, 'existing' => $existing];
    }

    /**
     * Every FO on the list with where it sits, for the handset.
     *
     * An FO never crosses a section or an EPA (checked against the whole of
     * PMU's first file), so the first resolved row speaks for all of them.
     *
     * @return Collection<int, object>
     */
    public function fos(?string $districtId = null): Collection
    {
        // Postgres has no max() for uuid; a text cast sorts the same way and
        // every row of one FO carries the same value anyway.
        $uuid = fn (string $column): string => DB::connection()->getDriverName() === 'pgsql'
            ? "max({$column}::text) as {$column}"
            : "max({$column}) as {$column}";

        return RosterEntry::query()
            ->whereNotNull('source_fo_code')
            ->when($districtId, fn ($q) => $q->where('district_id', $districtId))
            ->groupBy('source_fo_code')
            ->orderBy('source_fo_code')
            ->get([
                'source_fo_code as fo_code',
                DB::raw('max(source_fo_name) as fo_name'),
                DB::raw($uuid('district_id')),
                DB::raw($uuid('epa_id')),
                DB::raw($uuid('section_id')),
                DB::raw('count(*) as members'),
            ])
            ->map(fn (RosterEntry $row) => (object) $row->getAttributes());
    }
}
