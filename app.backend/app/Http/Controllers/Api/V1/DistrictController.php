<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\District;
use Illuminate\Http\JsonResponse;

/**
 * Read-only district reference. Used by farmer/group/dealer form selects.
 * No write endpoints — districts are seeded from the canonical CSV; if the
 * list ever changes, update the CSV + re-run the seeder.
 */
class DistrictController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = District::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'code', 'vote_code', 'name'])
            ->map(fn (District $d) => [
                'id' => (string) $d->id,
                'code' => $d->code,
                'vote_code' => $d->vote_code,
                'name' => $d->name,
            ])
            ->all();

        return response()->json(['data' => $rows]);
    }
}
