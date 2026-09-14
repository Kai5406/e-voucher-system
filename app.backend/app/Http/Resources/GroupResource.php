<?php

namespace App\Http\Resources;

use App\Models\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'group_code' => $this->group_code,
            'client_reference' => $this->client_reference,
            'name' => $this->name,
            'type' => $this->type,
            // What members are texted in unless they have their own.
            'language' => $this->language?->value,
            'language_label' => $this->language?->label(),

            'district_id' => $this->district_id,
            'district' => $this->whenLoaded('district', fn () => $this->district ? [
                'id' => $this->district->id,
                'code' => $this->district->code,
                'vote_code' => $this->district->vote_code,
                'name' => $this->district->name,
            ] : null),

            'epa_id' => $this->epa_id,
            'epa' => $this->whenLoaded('epa', fn () => $this->epa ? [
                'id' => $this->epa->id,
                'code' => $this->epa->code,
                'name' => $this->epa->name,
            ] : null),

            // Leadership, resolved from the members who hold an office. Keyed
            // by role so the UI can address a slot directly and render an empty
            // one as "not designated yet" rather than having to search a list.
            'office_bearers' => $this->whenLoaded(
                'officeBearers',
                fn () => $this->officeBearerSlots(),
            ),
            'leadership_missing' => $this->whenLoaded(
                'officeBearers',
                fn () => $this->missingOfficeRoles(),
            ),
            'leadership_complete' => $this->whenLoaded(
                'officeBearers',
                fn () => $this->missingOfficeRoles() === [],
            ),

            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
            'status' => $this->status,
            'max_members' => $this->max_members,

            'validation_status' => $this->validation_status,
            'validated_at' => $this->validated_at,
            'validated_by_id' => $this->validated_by_id,
            'validation_note' => $this->validation_note,

            'registered_by_id' => $this->registered_by_id,
            'farmers_count' => $this->when(
                $this->farmers_count !== null,
                fn () => (int) $this->farmers_count,
            ),
            'redeemed_vouchers_count' => $this->when(
                $this->redeemed_vouchers_count !== null,
                fn () => (int) $this->redeemed_vouchers_count,
            ),
            'farmers' => $this->whenLoaded('farmers', fn () => $this->farmers->map(fn ($farmer) => [
                'id' => $farmer->id,
                'farmer_code' => $farmer->farmer_code,
                'full_name' => $farmer->full_name,
                'national_id' => $farmer->national_id,
                'phone' => $farmer->phone,
                'gender' => $farmer->gender,
                'age' => $farmer->age,
                'household_size' => $farmer->household_size,
                'farm_size_ha' => $farmer->farm_size_ha,
                'disability_status' => $farmer->disability_status,
                'biometric_ref' => $farmer->biometric_ref,
                'office_role' => $farmer->office_role,
                'validation_status' => $farmer->validation_status,
                'allocation_status' => $farmer->allocation_status ?? 'NONE',
            ])->values()),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * One entry per office, present or not.
     *
     * @return array<string, array<string, mixed>|null>
     */
    private function officeBearerSlots(): array
    {
        $held = $this->officeBearers->keyBy('office_role');

        $slots = [];
        foreach (Group::OFFICE_ROLES as $role) {
            $farmer = $held->get($role);
            $slots[$role] = $farmer === null ? null : [
                'farmer_id' => $farmer->id,
                'farmer_code' => $farmer->farmer_code,
                'name' => $farmer->full_name,
                'national_id' => $farmer->national_id,
                'phone' => $farmer->phone,
                'validation_status' => $farmer->validation_status,
            ];
        }

        return $slots;
    }

    /**
     * @return list<string>
     */
    private function missingOfficeRoles(): array
    {
        $held = $this->officeBearers->pluck('office_role')->all();

        return array_values(array_diff(Group::OFFICE_ROLES, $held));
    }
}
