<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePackageRequest;
use App\Http\Requests\Api\V1\UpdatePackageRequest;
use App\Http\Resources\PackageResource;
use App\Models\Package;
use App\Services\PackageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PackageController extends Controller
{
    public function __construct(private readonly PackageService $packages) {}

    public function index(): AnonymousResourceCollection
    {
        return PackageResource::collection(
            Package::query()->with(['season', 'items'])->withCount('vouchers')->latest()->get()
        );
    }

    public function store(StorePackageRequest $request): JsonResponse
    {
        $package = $this->packages->create($request->validated());

        return PackageResource::make($package->load('season'))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Package $package): PackageResource
    {
        return PackageResource::make($package->load(['season', 'items'])->loadCount('vouchers'));
    }

    public function update(UpdatePackageRequest $request, Package $package): PackageResource
    {
        return PackageResource::make(
            $this->packages->update($package, $request->validated())->load('season')
        );
    }

    public function destroy(Package $package): JsonResponse
    {
        $this->packages->delete($package);

        return response()->json(null, 204);
    }
}
