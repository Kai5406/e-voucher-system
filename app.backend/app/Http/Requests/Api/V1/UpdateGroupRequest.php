<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Group;
use App\Models\RosterEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateGroupRequest extends FormRequest
{
    /**
     * Authorization is handled by `permission:groups.update` route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(GroupValidationRules::normaliseGroupCode($this->input('group_code')));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $group = $this->route('group');

        return GroupValidationRules::shared()
            + GroupValidationRules::groupCode($group instanceof Group ? $group : null);
    }

    /**
     * An FO on PMU's list keeps the list's code. The list is matched to the
     * group by that code, and its members' voucher numbers are built from
     * it: renaming it here would cut the group off from the list and leave
     * printed numbers that no longer start with the group's code.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $group = $this->route('group');
            if (! $group instanceof Group || ! $this->filled('group_code')) {
                return;
            }

            $code = (string) $this->input('group_code');
            if ($code === $group->group_code) {
                return;
            }

            if (RosterEntry::query()->forFo($group->group_code)->exists()) {
                $validator->errors()->add(
                    'group_code',
                    "This FO code comes from PMU's beneficiary list and cannot be changed here.",
                );
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return GroupValidationRules::messages();
    }
}
