<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Group;
use App\Services\VoucherEligibilityService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Allocating one package to every eligible member of a group.
 *
 * Deliberately thin next to {@see StoreVoucherRequest}. That request refuses the
 * whole call when the one farmer named is ineligible, which is right for a
 * single allocation. Here *member* ineligibility is expected — some will not be
 * validated yet, some will already hold the entitlement — and it is reported per
 * farmer in the response rather than rejected up front. Validating that here
 * would mean one unvalidated member blocks the other twenty-four.
 *
 * The group itself is the exception. An unvalidated or suspended group refuses
 * the whole call: validation is where somebody confirms the membership is real,
 * so issuing against an unchecked roster is not a per-member problem to report,
 * it is a run that should not start.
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

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('group_id')) {
                    return;
                }

                $group = Group::query()->find($this->input('group_id'));
                if ($group === null) {
                    return;
                }

                $refusal = app(VoucherEligibilityService::class)->groupRefusalFor($group);
                if ($refusal !== null) {
                    $validator->errors()->add('group_id', $refusal);
                }
            },
        ];
    }
}
