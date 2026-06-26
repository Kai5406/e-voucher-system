<?php

namespace App\Services;

use App\Models\AgroDealer;
use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\GroupVillageHead;
use App\Models\Region;
use App\Models\Section;
use App\Models\TraditionalAuthority;
use App\Models\Village;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Reference-data writes for the admin-unit cluster. The hierarchy ships
 * with FK constraints that mostly `restrictOnDelete` upward, but operational
 * tables (groups, agro-dealers, farmers) use `nullOnDelete` so deleting a
 * leaf doesn't orphan a farmer record.
 *
 * What this service guards is the *expensive* deletes — wiping a district
 * silently nulls every farmer's location chain, which is almost certainly
 * a mistake. We block destructive deletes when dependent rows exist and
 * surface a 422 with a count, the same shape Laravel uses for validation.
 */
class AdminUnitService
{
    /**
     * Block a delete when the model has rows that would be cascaded or nulled.
     * The caller can pass an array of `[label => count]` entries — we throw
     * if any count is greater than zero.
     *
     * @param  array<string, int>  $dependencies
     */
    private function guardAgainstDependents(string $label, array $dependencies): void
    {
        $blockers = array_filter($dependencies, fn (int $n) => $n > 0);
        if (empty($blockers)) {
            return;
        }

        $parts = [];
        foreach ($blockers as $kind => $n) {
            $parts[] = $n.' '.$kind;
        }

        throw ValidationException::withMessages([
            'id' => "Cannot delete this {$label}: still referenced by ".implode(', ', $parts).
                '. Reassign or remove those records first.',
        ]);
    }

    public function deleteRegion(Region $region): void
    {
        $this->guardAgainstDependents('region', [
            'districts' => $region->districts()->count(),
        ]);
        Auditor::log('admin_unit.region_deleted', $region, ['name' => $region->name, 'code' => $region->code]);
        $region->delete();
    }

    public function deleteDistrict(District $district): void
    {
        $this->guardAgainstDependents('district', [
            'EPAs' => $district->extensionPlanningAreas()->count(),
            'TAs' => $district->traditionalAuthorities()->count(),
            'groups' => Group::query()->where('district_id', $district->id)->count(),
            'agro-dealers' => AgroDealer::query()->where('district_id', $district->id)->count(),
        ]);
        Auditor::log('admin_unit.district_deleted', $district, ['name' => $district->name, 'code' => $district->code]);
        $district->delete();
    }

    public function deleteEpa(ExtensionPlanningArea $epa): void
    {
        $this->guardAgainstDependents('EPA', [
            'sections' => $epa->sections()->count(),
            'groups' => Group::query()->where('epa_id', $epa->id)->count(),
            'agro-dealers' => AgroDealer::query()->where('epa_id', $epa->id)->count(),
        ]);
        Auditor::log('admin_unit.epa_deleted', $epa, ['name' => $epa->name, 'code' => $epa->code]);
        $epa->delete();
    }

    public function deleteTa(TraditionalAuthority $ta): void
    {
        $this->guardAgainstDependents('TA', [
            'GVHs' => $ta->groupVillageHeads()->count(),
            'farmers' => Farmer::query()->where('ta_id', $ta->id)->count(),
        ]);
        Auditor::log('admin_unit.ta_deleted', $ta, ['name' => $ta->name, 'code' => $ta->code]);
        $ta->delete();
    }

    public function deleteGvh(GroupVillageHead $gvh): void
    {
        $this->guardAgainstDependents('GVH', [
            'villages' => $gvh->villages()->count(),
            'farmers' => Farmer::query()->where('gvh_id', $gvh->id)->count(),
        ]);
        Auditor::log('admin_unit.gvh_deleted', $gvh, ['name' => $gvh->name, 'code' => $gvh->code]);
        $gvh->delete();
    }

    public function deleteVillage(Village $village): void
    {
        $this->guardAgainstDependents('village', [
            'farmers' => Farmer::query()->where('village_id', $village->id)->count(),
        ]);
        Auditor::log('admin_unit.village_deleted', $village, ['name' => $village->name, 'code' => $village->code]);
        $village->sections()->detach();
        $village->delete();
    }

    public function deleteSection(Section $section): void
    {
        $this->guardAgainstDependents('section', [
            'farmers' => Farmer::query()->where('section_id', $section->id)->count(),
        ]);
        Auditor::log('admin_unit.section_deleted', $section, ['name' => $section->name, 'code' => $section->code]);
        $section->villages()->detach();
        $section->delete();
    }

    /**
     * Snake-cased classname to action prefix (admin_unit.<X>_created etc.).
     */
    private const ACTION_KEYS = [
        Region::class => 'region',
        District::class => 'district',
        ExtensionPlanningArea::class => 'epa',
        TraditionalAuthority::class => 'ta',
        GroupVillageHead::class => 'gvh',
        Village::class => 'village',
        Section::class => 'section',
    ];

    /**
     * Audit a fresh admin-unit row. Call AFTER `create()` so the row has an ID.
     */
    public function logCreated(Model $model): void
    {
        $key = self::ACTION_KEYS[$model::class] ?? null;
        if (! $key) {
            return;
        }
        Auditor::log("admin_unit.{$key}_created", $model, [
            'name' => $model->getAttribute('name'),
            'code' => $model->getAttribute('code'),
        ]);
    }

    /**
     * Fill + save a model and log a structured field-level diff. Centralised so
     * future audit hooks land in one place rather than scattered across seven
     * controllers.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(Model $model, array $data): Model
    {
        Auditor::track($model);
        $model->fill($data);
        $model->save();

        $key = self::ACTION_KEYS[$model::class] ?? null;
        if ($key) {
            Auditor::logChange("admin_unit.{$key}_updated", $model);
        }

        return $model;
    }
}
