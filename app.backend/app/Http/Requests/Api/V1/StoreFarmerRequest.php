<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\PhoneOwnership;
use App\Enums\SmsLanguage;
use App\Http\Requests\Api\V1\Concerns\ReplaysClientReference;
use App\Models\Farmer;
use App\Models\Group;
use App\Rules\NationalId;
use App\Rules\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFarmerRequest extends FormRequest
{
    use ReplaysClientReference;

    /**
     * Authorization is handled by `permission:farmers.update` route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function replayModel(): string
    {
        return Farmer::class;
    }

    /**
     * Upper-case the national ID before validation so the unique check, the
     * replay lookup and the stored value all see the same string.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('national_id')) {
            $this->merge(['national_id' => NationalId::normalise($this->input('national_id'))]);
        }

        if ($this->has('phone')) {
            // Store one spelling. A number that will not normalise is left as
            // typed so the rule can name the problem against the field the
            // officer can still fix, rather than being silently blanked.
            $normalised = PhoneNumber::normalise($this->input('phone'));
            if ($normalised !== null) {
                $this->merge(['phone' => $normalised]);
            }
        }

        // Decide the ownership before validating, not after. `required_unless`
        // compares against the value in the request, and an absent field is
        // not equal to SELF — so leaving this out would refuse every older
        // client that sends a phone and nothing else, which is the opposite of
        // what the nullable rule is for.
        $this->merge([
            'phone_belongs_to' => $this->input('phone_belongs_to')
                ?: PhoneOwnership::default()->value,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // A retry of a capture that already landed must not be rejected by the
        // very row its first attempt created. Every rule below that looks at
        // existing farmers exempts it.
        $replay = $this->replay();

        return [
            'client_reference' => $this->clientReferenceRule(),

            'group_id' => [
                'required',
                'uuid',
                Rule::exists('groups', 'id'),
                function (string $attribute, mixed $value, \Closure $fail) use ($replay): void {
                    if ($replay !== null) {
                        return;
                    }
                    $group = Group::find($value);
                    if (! $group || $group->max_members === null) {
                        return;
                    }
                    $count = Farmer::where('group_id', $value)->count();
                    if ($count >= $group->max_members) {
                        $fail("This group is full ({$group->max_members} members max).");
                    }
                },
            ],
            // Farmer-level location chain (mirrors FISP's Beneficiary). All
            // nullable so the FE can ship a partial chain when the village's
            // section pivot is empty; the UI flags the gap for follow-up.
            'ta_id' => ['nullable', 'uuid', 'exists:traditional_authorities,id'],
            'gvh_id' => ['nullable', 'uuid', 'exists:group_village_heads,id'],
            'village_id' => ['nullable', 'uuid', 'exists:villages,id'],
            'section_id' => ['nullable', 'uuid', 'exists:sections,id'],

            'full_name' => ['required', 'string', 'max:255'],
            'national_id' => [
                'required',
                'string',
                new NationalId,
                Rule::unique('farmers', 'national_id')->ignore($this->replayKey()),
            ],
            'phone' => ['required', 'string', 'max:32', new PhoneNumber],
            // Whose handset this is. Nullable rather than required so an older
            // client that does not send it still works, and the column default
            // is the honest reading: a number given without comment is theirs.
            'phone_belongs_to' => ['nullable', Rule::enum(PhoneOwnership::class)],
            // Required for a borrowed phone, because "whose number is this"
            // cannot be answered six months later, and an officer chasing a
            // failed delivery needs somebody to ask for.
            'phone_owner_name' => [
                'nullable',
                'string',
                'max:120',
                'required_unless:phone_belongs_to,'.PhoneOwnership::SELF->value,
            ],
            // Empty means "as the group" — the common case.
            'language' => ['nullable', 'string', Rule::enum(SmsLanguage::class)],
            'gender' => ['required', 'string', 'in:M,F'],
            'age' => ['required', 'integer', 'min:0', 'max:120'],
            'household_size' => ['required', 'integer', 'min:1', 'max:50'],
            'farm_size_ha' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'disability_status' => ['nullable', 'string', 'in:NONE,PHYSICAL,VISUAL,HEARING'],
            'thumb_ref' => ['nullable', 'string', 'max:128'],
            'biometric_ref' => ['nullable', 'string', 'max:128'],
            'office_role' => [
                'nullable',
                'string',
                'in:CHAIRPERSON,SECRETARY,TREASURER',
                // Only one farmer per role per group. We check it here at
                // request validation so the error lands cleanly on the field
                // instead of bubbling up as a 500 from a DB unique violation.
                function (string $attribute, mixed $value, \Closure $fail) use ($replay): void {
                    if (! $value || $replay !== null) {
                        return;
                    }
                    $groupId = $this->input('group_id');
                    if (! $groupId) {
                        return;
                    }
                    $exists = Farmer::where('group_id', $groupId)
                        ->where('office_role', $value)
                        ->exists();
                    if ($exists) {
                        $fail("This group already has a {$value}.");
                    }
                },
            ],
            // Georeference. Required of a field handset and optional from a
            // desk, and `client_reference` is what tells the two apart: only
            // the mobile apps send one, because only they need a retry to be a
            // replay. PMU made the point mandatory at registration in October
            // 2026, so an officer who is standing next to the farmer must
            // record where that was. A clerk correcting a record from an
            // office has no honest point to give, and a required field there
            // would only teach somebody to invent one.
            'gps_lat' => ['required_with:client_reference', 'nullable', 'numeric', 'between:-90,90'],
            'gps_lng' => ['required_with:client_reference', 'nullable', 'numeric', 'between:-180,180'],
            'validation_status' => ['nullable', 'string', 'in:PENDING,VALIDATED,REJECTED,DEREGISTERED'],
            'validation_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            // The default reads "The gps lat field is required when client
            // reference is present", which names two things an officer has
            // never heard of to explain one they can fix.
            'gps_lat.required_with' => 'This registration carries no GPS point. Record the location on the handset and send it again.',
            'gps_lng.required_with' => 'This registration carries no GPS point. Record the location on the handset and send it again.',
        ];
    }
}
