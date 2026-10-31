<?php

namespace App\Support\Roster;

use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\Section;

/**
 * District, EPA and section names on PMU's list, to the places on file.
 *
 * Case- and spelling-tolerant (RosterNormaliser plus the checked corrections
 * in RosterAliases) but never fuzzy: an unknown name resolves to null rather
 * than being attached to whichever real place looked closest.
 *
 * Shared by the import and by `roster:relink-places`, which puts links back
 * from the names each row keeps in its `source_*` columns.
 */
class RosterPlaces
{
    /** @var array<string, string>|null district key => id */
    private ?array $districts = null;

    /** @var array<string, string>|null "DISTRICTID|EPAKEY" => id */
    private ?array $epas = null;

    /** @var array<string, string>|null "EPAID|SECTIONKEY" => id */
    private ?array $sections = null;

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string} district, EPA and section ids
     */
    public function resolve(?string $district, ?string $epa, ?string $section): array
    {
        $districtId = $this->district($district);
        $epaId = $districtId === null ? null : $this->epa($districtId, $epa);
        $sectionId = $epaId === null ? null : $this->section($epaId, $section);

        return [$districtId, $epaId, $sectionId];
    }

    private function district(?string $value): ?string
    {
        $this->districts ??= District::query()->get(['id', 'name'])
            ->mapWithKeys(fn (District $d) => [RosterNormaliser::referenceKey($d->name) => $d->id])
            ->all();

        $key = RosterAliases::district(RosterNormaliser::referenceKey((string) $value));

        return $key === '' ? null : ($this->districts[$key] ?? null);
    }

    private function epa(string $districtId, ?string $value): ?string
    {
        $this->epas ??= ExtensionPlanningArea::query()->get(['id', 'district_id', 'name'])
            ->mapWithKeys(fn (ExtensionPlanningArea $e) => [
                $e->district_id.'|'.RosterNormaliser::referenceKey($e->name) => $e->id,
            ])
            ->all();

        $key = RosterAliases::epa(RosterNormaliser::referenceKey((string) $value));

        return $key === '' ? null : ($this->epas[$districtId.'|'.$key] ?? null);
    }

    private function section(string $epaId, ?string $value): ?string
    {
        $this->sections ??= Section::query()->get(['id', 'epa_id', 'name'])
            ->mapWithKeys(fn (Section $s) => [
                $s->epa_id.'|'.RosterNormaliser::referenceKey($s->name) => $s->id,
            ])
            ->all();

        $key = RosterAliases::section(RosterNormaliser::referenceKey((string) $value));

        return $key === '' ? null : ($this->sections[$epaId.'|'.$key] ?? null);
    }
}
