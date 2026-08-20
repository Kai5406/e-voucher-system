<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Farmer;
use App\Models\Package;
use App\Services\VoucherEligibilityService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVoucherRequest extends FormRequest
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
        return [
            'farmer_id' => [
                'required',
                'uuid',
                Rule::exists('farmers', 'id'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $farmer = Farmer::find($value);
                    if ($farmer === null) {
                        return;
                    }
                    // Group first, matching refusalFor(): an unvalidated group
                    // blocks every one of its members, so validating this
                    // farmer alone would leave the officer exactly as stuck.
                    $eligibility = app(VoucherEligibilityService::class);
                    $reason = $eligibility->groupReasonFor($farmer)
                        ?? $eligibility->unvalidatedReason($farmer);
                    if ($reason !== null) {
                        $fail($reason);
                    }
                },
            ],
            'package_id' => [
                'required',
                'uuid',
                Rule::exists('packages', 'id'),
                // The entitlement clash lands on package_id — the package is
                // what the user can change — while "farmer not validated" is
                // reported against farmer_id above. The service repeats both
                // inside its transaction; these copies exist so a refusal
                // arrives as a 422 on the right field rather than a 500.
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $farmerId = $this->input('farmer_id');
                    if (! is_string($farmerId) || $farmerId === '') {
                        return;
                    }

                    $farmer = Farmer::find($farmerId);
                    $package = Package::find($value);
                    if ($farmer === null || $package === null) {
                        return;
                    }

                    $reason = app(VoucherEligibilityService::class)->entitlementReason($farmer, $package);
                    if ($reason !== null) {
                        $fail($reason);
                    }
                },
            ],
        ];
    }
}
