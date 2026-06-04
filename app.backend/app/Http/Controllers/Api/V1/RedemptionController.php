<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreRedemptionRequest;
use App\Http\Resources\RedemptionResource;
use App\Models\Redemption;
use App\Services\RedemptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RedemptionController extends Controller
{
    public function __construct(private readonly RedemptionService $redemptions) {}

    public function index(): AnonymousResourceCollection
    {
        return RedemptionResource::collection(
            Redemption::query()->with(['voucher', 'agroDealer'])->latest('redeemed_at')->get()
        );
    }

    public function store(StoreRedemptionRequest $request): JsonResponse
    {
        $redemption = $this->redemptions->redeem($request->validated(), $request->user());

        return RedemptionResource::make($redemption->load(['voucher', 'agroDealer']))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Redemption $redemption): RedemptionResource
    {
        return RedemptionResource::make($redemption->load(['voucher', 'agroDealer']));
    }
}
