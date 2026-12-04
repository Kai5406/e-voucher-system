<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use App\Services\SupplierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/** Agro-dealers: the companies behind the selling points. */
class SupplierController extends Controller
{
    public function __construct(private readonly SupplierService $suppliers) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Supplier::query()->withCount('sellingPoints');

        if ($search = $request->query('search')) {
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $like = '%'.$search.'%';
            $query->where(fn ($q) => $q->where('name', $op, $like)->orWhere('code', $op, $like));
        }

        $query->orderBy('name');

        if ($request->boolean('all')) {
            return SupplierResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return SupplierResource::collection($query->paginate($perPage));
    }

    public function store(SupplierRequest $request): JsonResponse
    {
        $supplier = $this->suppliers->create($request->validated());

        return SupplierResource::make($this->loaded($supplier))->response()->setStatusCode(201);
    }

    public function show(Supplier $supplier): SupplierResource
    {
        return SupplierResource::make($this->loaded($supplier));
    }

    public function update(SupplierRequest $request, Supplier $supplier): SupplierResource
    {
        return SupplierResource::make($this->loaded($this->suppliers->update($supplier, $request->validated())));
    }

    public function destroy(Supplier $supplier): JsonResponse
    {
        $this->suppliers->delete($supplier);

        return response()->json(null, 204);
    }

    private function loaded(Supplier $supplier): Supplier
    {
        return $supplier->load('sellingPoints.user')->loadCount('sellingPoints');
    }
}
