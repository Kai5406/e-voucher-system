<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One line of PMU's list, as shown to whoever is deciding whether it is the
 * person in front of them.
 *
 * The source values are sent as-is and labelled as such. An enumerator
 * resolving a doubtful match needs to see the typo — "the list says TSBS757,
 * your card says H6AEQT1G" is the information that settles it, and a cleaned
 * value would hide exactly that.
 */
class RosterEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label(),

            // What PMU sent, untouched.
            'serial' => $this->source_serial,
            'name' => $this->source_name,
            'national_id' => $this->source_national_id,
            'gender' => $this->source_gender,
            'fo_code' => $this->source_fo_code,
            'fo_name' => $this->source_fo_name,
            'add' => $this->source_add,
            'district_name' => $this->source_district,
            'epa_name' => $this->source_epa,
            'section_name' => $this->source_section,

            // What the system made of it.
            'national_id_well_formed' => (bool) $this->national_id_well_formed,
            'resolved_gender' => $this->gender,
            'placed' => $this->isPlaced(),
            'district_id' => $this->district_id,
            'epa_id' => $this->epa_id,
            'section_id' => $this->section_id,

            // Where the marry-up stands.
            'match_state' => $this->match_state->value,
            'match_state_label' => $this->match_state->label(),
            'match_method' => $this->match_method?->value,
            'match_method_label' => $this->match_method?->label(),
            'match_note' => $this->match_note,
            'matched_at' => $this->matched_at?->toIso8601String(),
            'farmer_id' => $this->farmer_id,
            'farmer' => $this->whenLoaded('farmer', fn () => $this->farmer === null ? null : [
                'id' => $this->farmer->id,
                'farmer_code' => $this->farmer->farmer_code,
                'full_name' => $this->farmer->full_name,
                'national_id' => $this->farmer->national_id,
                // Enough of the verified person to show the line and the
                // person side by side on the line's own page.
                'gender' => $this->farmer->gender,
                'age' => $this->farmer->age,
                'phone' => $this->farmer->phone,
                'has_photo' => filled($this->farmer->photo_path),
                'validation_status' => $this->farmer->validation_status,
                'created_at' => $this->farmer->created_at?->toIso8601String(),
                'fingerprint_count' => $this->farmer->fingerprints_count,
                'group_name' => $this->farmer->relationLoaded('group') ? $this->farmer->group?->name : null,
            ]),
            'matched_by' => $this->whenLoaded('matchedBy', fn () => $this->matchedBy === null ? null : [
                'id' => $this->matchedBy->id,
                'name' => $this->matchedBy->name,
            ]),

            // Where it came from, so a row can be read back against the file.
            'source_file' => $this->source_file,
            'source_sheet' => $this->source_sheet,
            'source_row' => $this->source_row,
        ];
    }
}
