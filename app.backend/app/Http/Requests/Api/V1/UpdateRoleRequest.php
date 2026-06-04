<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Role $role */
        $role = $this->route('role');

        return [
            'name' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-z0-9_\-]+$/i',
                Rule::unique('roles', 'name')->ignore($role->getKey()),
            ],
        ];
    }
}
