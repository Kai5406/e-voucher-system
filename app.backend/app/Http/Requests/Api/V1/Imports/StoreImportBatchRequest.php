<?php

namespace App\Http\Requests\Api\V1\Imports;

use App\Enums\ImportMode;
use App\Enums\ImportType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Upload a spreadsheet to import.
 *
 * `.xls` is accepted by the validator but refused by the reader with an
 * instruction to re-save it as .xlsx — a clear message beats "unsupported
 * file type" from a validator that cannot explain itself.
 */
class StoreImportBatchRequest extends FormRequest
{
    /**
     * Authorization is handled by the `permission:roster.import` route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Enum values are lower case (`dry_run`, `commit`). The console sent
     * `DRY_RUN` / `COMMIT` from its first day, so every upload from the
     * Roster page was refused with "The selected mode is invalid" and no
     * list was ever loaded on the live server (found 2026-10-31, with
     * PMU's Balaka file). Case is not a decision anybody makes, so it is
     * not a reason to refuse an official list.
     */
    protected function prepareForValidation(): void
    {
        foreach (['type', 'mode'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => strtolower(trim($this->input($field)))]);
            }
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // 50 MB. PMU's 23,000-row list is 1.3 MB, so this is generous
            // enough for a national list without inviting an accident.
            'file' => ['required', 'file', 'max:51200', 'mimes:xlsx,xls,csv,txt'],
            'type' => ['required', Rule::enum(ImportType::class)],
            'mode' => ['required', Rule::enum(ImportMode::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mode.required' => 'Say whether this is a dry run or a commit.',
        ];
    }
}
