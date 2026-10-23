<?php

namespace App\Http\Resources;

use App\Models\ImportBatchError;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ImportBatchError
 */
class ImportBatchErrorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ImportBatchError $error */
        $error = $this->resource;

        return [
            'id' => $error->getKey(),
            'sheet' => $error->sheet,
            'row_number' => $error->row_number,
            'key_value' => $error->key_value,
            'error_type' => $error->error_type->value,
            'severity' => $error->severity->value,
            'message' => $error->message,
            'row_data' => $error->row_data,
            'created_at' => $error->created_at?->toIso8601String(),
        ];
    }
}
