<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreSeasonRequest;
use App\Http\Requests\Api\V1\UpdateSeasonRequest;
use App\Http\Resources\SeasonResource;
use App\Models\Season;
use App\Services\SeasonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SeasonController extends Controller
{
    public function __construct(private readonly SeasonService $seasons) {}

    public function index(): AnonymousResourceCollection
    {
        return SeasonResource::collection(
            Season::query()->orderByDesc('year')->orderBy('name')->get()
        );
    }

    public function store(StoreSeasonRequest $request): JsonResponse
    {
        $season = $this->seasons->create($request->validated());

        return SeasonResource::make($season)->response()->setStatusCode(201);
    }

    public function show(Season $season): SeasonResource
    {
        return SeasonResource::make($season);
    }

    public function update(UpdateSeasonRequest $request, Season $season): SeasonResource
    {
        return SeasonResource::make($this->seasons->update($season, $request->validated()));
    }

    public function destroy(Season $season): JsonResponse
    {
        $this->seasons->delete($season);

        return response()->json(null, 204);
    }
}
