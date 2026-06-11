<?php

namespace App\Http\Requests\Api\V1;

/**
 * Shared validation rules for StoreGroupRequest / UpdateGroupRequest so the
 * three-office-bearer shape, district FK, and core group attributes can't
 * drift between create + edit. Pure data — no behaviour, no state.
 */
class GroupValidationRules
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function shared(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:CLUB,COOP'],
            // Location: groups sit at District + EPA. The granular customary
            // chain (TA → GVH → Village) and the section leaf live on each
            // farmer record so registration can capture the precise origin.
            // EPA is required; both FKs are nullOnDelete on the DB so a
            // group survives upstream reference-data churn.
            'district_id' => ['required', 'string', 'exists:districts,id'],
            'epa_id' => ['required', 'string', 'exists:extension_planning_areas,id'],

            // Office-bearers (chairperson + secretary + treasurer) — all
            // three are required for the group to be properly constituted.
            // Biometric refs are kept nullable because the capture pipeline
            // is still TBD; officers should fill them as devices arrive.
            'chairperson_name' => ['required', 'string', 'max:255'],
            'chairperson_national_id' => ['required', 'string', 'max:64'],
            'chairperson_phone' => ['required', 'string', 'max:32'],
            'chairperson_biometric_ref' => ['nullable', 'string', 'max:128'],

            'secretary_name' => ['required', 'string', 'max:255'],
            'secretary_national_id' => ['required', 'string', 'max:64'],
            'secretary_phone' => ['required', 'string', 'max:32'],
            'secretary_biometric_ref' => ['nullable', 'string', 'max:128'],

            'treasurer_name' => ['required', 'string', 'max:255'],
            'treasurer_national_id' => ['required', 'string', 'max:64'],
            'treasurer_phone' => ['required', 'string', 'max:32'],
            'treasurer_biometric_ref' => ['nullable', 'string', 'max:128'],

            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'status' => ['nullable', 'string', 'in:ACTIVE,SUSPENDED'],
            'max_members' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
