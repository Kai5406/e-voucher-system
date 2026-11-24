<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\SmsLanguage;
use App\Models\Group;
use Illuminate\Validation\Rule;

/**
 * Shared validation rules for StoreGroupRequest / UpdateGroupRequest so the
 * district FK and core group attributes can't drift between create + edit.
 * Pure data — no behaviour, no state.
 */
class GroupValidationRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function shared(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Farmer Organisations come in three shapes. An association is
            // the umbrella form — clubs and cooperatives federate into one.
            'type' => ['required', 'string', 'in:CLUB,COOP,ASSOCIATION'],
            // The language members are texted in. Optional on the wire so a
            // handset that predates the field still syncs; the service fills
            // in the programme default.
            'language' => ['nullable', 'string', Rule::enum(SmsLanguage::class)],
            // Location: groups sit at District + EPA. The granular customary
            // chain (TA → GVH → Village) and the section leaf live on each
            // farmer record so registration can capture the precise origin.
            // EPA is required; both FKs are nullOnDelete on the DB so a
            // group survives upstream reference-data churn.
            'district_id' => ['required', 'string', 'exists:districts,id'],
            'epa_id' => ['required', 'string', 'exists:extension_planning_areas,id'],

            // Office bearers are deliberately absent. Leadership is a member
            // with an `office_role` — see the farmers table — not three names
            // typed onto the group. A group with no treasurer yet is reported
            // as incomplete rather than refused, because that is how a group is
            // actually formed: register the members, then designate the bearers
            // from among them.

            'gps_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'status' => ['nullable', 'string', 'in:ACTIVE,SUSPENDED'],
            'max_members' => ['nullable', 'integer', 'min:1', 'max:32000'],
        ];
    }

    /**
     * The FO code, e.g. BLK007: what the group is known by and what its
     * members' voucher numbers start with. Optional; a blank one on create
     * gets a generated code, as before. Unique within the office.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function groupCode(?Group $ignore = null): array
    {
        return [
            'group_code' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^[A-Z0-9][A-Z0-9-]{1,19}$/',
                Rule::unique('groups', 'group_code')->ignore($ignore?->getKey()),
            ],
        ];
    }

    /**
     * Upper-case and trimmed, so "blk007 " and "BLK007" are the same code.
     *
     * @return array<string, string|null>
     */
    public static function normaliseGroupCode(mixed $value): array
    {
        if (! is_string($value)) {
            return [];
        }

        $code = strtoupper(trim($value));

        return ['group_code' => $code === '' ? null : $code];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'group_code.regex' => 'Use capital letters, digits and dashes only, e.g. BLK007.',
            'group_code.unique' => 'Another group already uses this FO code.',
        ];
    }
}
