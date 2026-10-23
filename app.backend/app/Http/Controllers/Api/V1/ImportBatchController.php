<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ImportMode;
use App\Enums\ImportType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Imports\StoreImportBatchRequest;
use App\Http\Resources\ImportBatchErrorResource;
use App\Http\Resources\ImportBatchResource;
use App\Models\ImportBatch;
use App\Models\ImportBatchError;
use App\Services\CsvExporter;
use App\Services\Imports\ImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Imports: upload, watch, read the row-by-row report.
 *
 * Ported from the FISP 2026/27 redemption system. For the beneficiary roster
 * the report is the point: it is the data-cleaning worklist, so `errors` and
 * `exportErrors` matter as much as `store`.
 */
class ImportBatchController extends Controller
{
    public function __construct(private readonly ImportService $imports) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min(200, (int) $request->query('per_page', 25)));

        return ImportBatchResource::collection($this->imports->query($request->query())->paginate($perPage)->appends($request->query()));
    }

    /**
     * Which import types are available and what each expects.
     */
    public function types(): JsonResponse
    {
        return response()->json(['data' => collect(ImportType::available())->map(fn (ImportType $type) => [
            'value' => $type->value,
            'label' => $type->label(),
        ])->values()]);
    }

    public function store(StoreImportBatchRequest $request): JsonResponse
    {
        $batch = $this->imports->upload(
            $request->user(),
            $request->file('file'),
            ImportType::from((string) $request->validated('type')),
            ImportMode::from((string) $request->validated('mode')),
            (array) $request->validated('options', []),
            $request->validated('scope'),
        );

        return ImportBatchResource::make($batch->load('uploadedBy'))->response()->setStatusCode(201);
    }

    public function show(Request $request, ImportBatch $import): ImportBatchResource
    {
        $this->assertVisible($request, $import);

        return ImportBatchResource::make($import->load('uploadedBy'));
    }

    public function errors(Request $request, ImportBatch $import): AnonymousResourceCollection
    {
        $this->assertVisible($request, $import);
        $perPage = max(1, min(500, (int) $request->query('per_page', 50)));
        $query = $import->errors()->orderBy('row_number');
        if ($request->filled('severity')) {
            $query->where('severity', (string) $request->query('severity'));
        }
        if ($request->filled('error_type')) {
            $query->where('error_type', (string) $request->query('error_type'));
        }

        return ImportBatchErrorResource::collection($query->paginate($perPage)->appends($request->query()));
    }

    public function exportErrors(Request $request, ImportBatch $import, CsvExporter $csv): StreamedResponse
    {
        $this->assertVisible($request, $import);

        return $csv->stream($import->errors()->getQuery()->orderBy('row_number'), [
            'Sheet' => fn (ImportBatchError $e) => $e->sheet,
            'Row' => fn (ImportBatchError $e) => $e->row_number,
            'Key' => fn (ImportBatchError $e) => $e->key_value,
            'Severity' => fn (ImportBatchError $e) => $e->severity->value,
            'Error' => fn (ImportBatchError $e) => $e->error_type->value,
            'Message' => fn (ImportBatchError $e) => $e->message,
            'Row data' => fn (ImportBatchError $e) => $e->row_data,
        ], 'import-errors-'.substr((string) $import->getKey(), 0, 8));
    }

    public function cancel(Request $request, ImportBatch $import): ImportBatchResource
    {
        $this->assertVisible($request, $import);

        return ImportBatchResource::make($this->imports->cancel($request->user(), $import)->load('uploadedBy'));
    }

    /**
     * Kept as a seam. In the FISP original this hid other people's uploads
     * from a district user; here every import is an HQ act gated by
     * `roster.import`, so there is nothing to hide — but leaving the call
     * sites in place means adding jurisdiction later is one method.
     */
    private function assertVisible(Request $request, ImportBatch $import): void
    {
        //
    }
}
