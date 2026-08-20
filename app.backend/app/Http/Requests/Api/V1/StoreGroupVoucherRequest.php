<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Allocating one package to every eligible member of a group.
 *
 * Deliberately thin next to {@see StoreVoucherRequest}. That request refuses the
 * whole call when the one farmer named is ineligible, which is right for a
 * single allocation. Here ineligibility is expected — some members will not be
 * validated yet, some will already hold the entitlement — and it is reported per
 * farmer in the response rather than rejected up front. Validating it here would
 * mean one unvalidated member blocks the other twenty-four.
 */
class StoreGroupVoucherRequest extends FormRequest
{
    /**
     * Authorization is handled by `permission:vouchers.allocate` route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'group_id' => ['required', 'uuid', Rule::exists('groups', 'id')],
            'package_id' => ['required', 'uuid', Rule::exists('packages', 'id')],
        ];
    }
}
