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
        $district->delete();
    }

    public function deleteEpa(ExtensionPlanningArea $epa): void
    {
        $this->guardAgainstDependents('EPA', [
            'sections' => $epa->sections()->count(),
            'groups' => Group::query()->where('epa_id', $epa->id)->count(),
            'agro-dealers' => AgroDealer::query()->where('epa_id', $epa->id)->count(),
        ]);
        $epa->delete();
    }

    public function deleteTa(TraditionalAuthority $ta): void
    {
        $this->guardAgainstDependents('TA', [
            'GVHs' => $ta->groupVillageHeads()->count(),
            'farmers' => Farmer::query()->where('ta_id', $ta->id)->count(),
        ]);
        $ta->delete();
    }

    public function deleteGvh(GroupVillageHead $gvh): void
    {
        $this->guardAgainstDependents('GVH', [
            'villages' => $gvh->villages()->count(),
            'farmers' => Farmer::query()->where('gvh_id', $gvh->id)->count(),
        ]);
        $gvh->delete();
    }

    public function deleteVillage(Village $village): void
    {
        $this->guardAgainstDependents('village', [
            'farmers' => Farmer::query()->where('village_id', $village->id)->count(),
        ]);
        $village->sections()->detach();
        $village->delete();
    }

    public function deleteSection(Section $section): void
    {
        $this->guardAgainstDependents('section', [
            'farmers' => Farmer::query()->where('section_id', $section->id)->count(),
        ]);
        $section->villages()->detach();
        $section->delete();
    }

    /**
     * @param  array<int, string>  $villageIds
     */
    public function syncVillages(Section $section, array $villageIds): Section
    {
        $section->villages()->sync($villageIds);

        return $section->fresh();
    }

    /**
     * Fill + save a model. Centralised so future audit hooks land in one
     * place rather than scattered across seven controllers.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(Model $model, array $data): Model
    {
        $model->fill($data);
        $model->save();

        return $model;
    }
}
