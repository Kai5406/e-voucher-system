<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAgroDealerRequest;
use App\Http\Requests\Api\V1\UpdateAgroDealerRequest;
use App\Http\Resources\AgroDealerResource;
use App\Models\AgroDealer;
use App\Services\AgroDealerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AgroDealerController extends Controller
{
    public function __construct(private readonly AgroDealerService $dealers) {}

    public function index(): AnonymousResourceCollection
    {
        return AgroDealerResource::collection(
            AgroDealer::query()->with('user')->latest()->get()
        );
    }

    public function store(StoreAgroDealerRequest $request): JsonResponse
    {
        $dealer = $this->dealers->create($request->validated(), $request->user());

        return AgroDealerResource::make($dealer->load('user'))
            ->response()
            ->setStatusCode(201);
    }

    public function show(AgroDealer $agroDealer): AgroDealerResource
    {
        return AgroDealerResource::make($agroDealer->load('user'));
    }

    public function update(UpdateAgroDealerRequest $request, AgroDealer $agroDealer): AgroDealerResource
    {
        return AgroDealerResource::make(
            $this->dealers->update($agroDealer, $request->validated())->load('user')
        );
    }

    public function destroy(AgroDealer $agroDealer): JsonResponse
    {
        $this->dealers->delete($agroDealer);

        return response()->json(null, 204);
    }
}
