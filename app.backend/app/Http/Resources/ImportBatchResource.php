<?php

namespace App\Http\Resources;

use App\Models\ImportBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One uploaded file and how its run went. Ported from the FISP 2026/27
 * redemption system; `username` became `email` because that is what a user
 * is identified by here.
 *
 * @mixin ImportBatch
 */
class ImportBatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ImportBatch $batch */
        $batch = $this->resource;
        $uploader = $batch->relationLoaded('uploadedBy') ? $batch->uploadedBy : null;

        return [
            'id' => $batch->getKey(),
            'type' => $batch->type->value,
            'type_label' => $batch->type->label(),
            'mode' => $batch->mode->value,
            'status' => $batch->status->value,
            'status_label' => $batch->status->label(),
            'is_final' => $batch->status->isFinal(),
            'original_name' => $batch->original_name,
            'format_detected' => $batch->format_detected,
            'scope' => $batch->scope,
            'options' => $batch->options,
            'total_rows' => $batch->total_rows,
            'processed_rows' => $batch->processed_rows,
            'created_count' => $batch->created_count,
            'updated_count' => $batch->updated_count,
            'skipped_count' => $batch->skipped_count,
            'warning_count' => $batch->warning_count,
            'error_count' => $batch->error_count,
            'summary' => $batch->summary,
            'failure_message' => $batch->failure_message,
            'uploaded_by' => $uploader === null ? null : ['id' => $uploader->id, 'name' => $uploader->name, 'email' => $uploader->email],
            'started_at' => $batch->started_at?->toIso8601String(),
            'finished_at' => $batch->finished_at?->toIso8601String(),
            'created_at' => $batch->created_at?->toIso8601String(),
        ];
    }
}
