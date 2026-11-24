<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\ReplaysClientReference;
use App\Models\Group;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreGroupRequest extends FormRequest
{
    use ReplaysClientReference;

    /**
     * Authorization is handled by `permission:groups.update` route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function replayModel(): string
    {
        return Group::class;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // `client_reference` is create-only: an offline officer forms the group
        // and registers its members in one sitting, and a retry of that push
        // must not leave two groups behind. Editing a group is an online act,
        // so UpdateGroupRequest deliberately has no such key.
        return GroupValidationRules::shared() + GroupValidationRules::groupCode() + [
            'client_reference' => $this->clientReferenceRule(),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(GroupValidationRules::normaliseGroupCode($this->input('group_code')));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return GroupValidationRules::messages();
    }
}
