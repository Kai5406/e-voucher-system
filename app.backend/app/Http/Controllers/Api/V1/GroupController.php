<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreGroupRequest;
use App\Http\Requests\Api\V1\UpdateGroupRequest;
use App\Http\Resources\GroupResource;
use App\Models\Group;
use App\Services\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GroupController extends Controller
{
    public function __construct(private readonly GroupService $groups) {}

    public function index(): AnonymousResourceCollection
    {
        return GroupResource::collection(
            Group::query()->withCount('farmers')->latest()->get()
        );
    }

    public function store(StoreGroupRequest $request): JsonResponse
    {
        $group = $this->groups->create($request->validated(), $request->user());

        return GroupResource::make($group)
            ->response()
            ->setStatusCode(201);
    }

    public function show(Group $group): GroupResource
    {
        $group->loadCount('farmers')->load(['farmers' => fn ($q) => $q->orderBy('full_name')]);

        return GroupResource::make($group);
    }

    public function update(UpdateGroupRequest $request, Group $group): GroupResource
    {
        return GroupResource::make($this->groups->update($group, $request->validated()));
    }

    public function destroy(Group $group): JsonResponse
    {
        $this->groups->delete($group);

        return response()->json(null, 204);
    }
}
