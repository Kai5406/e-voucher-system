<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\GuardsSuperRole;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    use GuardsSuperRole;

    /**
     * Route middleware (`permission:users.update`) decides who may manage users
     * at all. This decides who may manage *this* user.
     *
     * Setting an account's email and password is equivalent to signing in as
     * it, so an administrator account may only be edited by another
     * administrator — otherwise `users.update` is a back door to the super-role
     * even with the role-assignment rule below in place.
     */
    public function authorize(): bool
    {
        $target = $this->route('user');

        if (! $target instanceof User) {
            return true;
        }

        return ! $target->hasRole($this->superRole()) || $this->actorIsSuper();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->getKey())],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['nullable', 'string', Password::defaults()],
            'user_type' => ['required', Rule::in(User::userTypes())],
            'working_district_id' => ['nullable', 'uuid', Rule::exists('districts', 'id')],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::exists('roles', 'name')],
            // Which offices they can work in. Left out = unchanged.
            'offices' => ['sometimes', 'array', 'min:1'],
            'offices.*' => ['uuid', 'distinct', Rule::exists('tenants', 'id')],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        return [
            fn (Validator $validator) => $this->validateSuperRoleAssignment($validator, $target),
        ];
    }
}
