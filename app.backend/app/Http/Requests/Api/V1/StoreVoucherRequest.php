<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Farmer;
use App\Models\Voucher;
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
                    if (! $farmer) {
                        return;
                    }
                    if ($farmer->validation_status !== 'VALIDATED') {
                        $fail('Farmer must be validated before vouchers can be allocated.');
                    }
                },
            ],
            'package_id' => [
                'required',
                'uuid',
                Rule::exists('packages', 'id'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $farmerId = $this->input('farmer_id');
                    if (! $farmerId) {
                        return;
                    }
                    $exists = Voucher::query()
                        ->where('farmer_id', $farmerId)
                        ->where('package_id', $value)
                        ->whereNotIn('status', ['CANCELLED'])
                        ->exists();
                    if ($exists) {
                        $fail('This package is already allocated to this farmer.');
                    }
                },
            ],
        ];
    }
}
