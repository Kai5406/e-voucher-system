<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    /**
     * List assignable role names (for user-management selects).
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Role::query()->orderBy('name')->pluck('name'),
        ]);
    }
}
