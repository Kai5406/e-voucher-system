<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SmsDeliveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\SmsLogResource;
use App\Models\OutboxMessage;
use App\Models\SmsLog;
use App\Services\Auditor;
use App\Services\CsvExporter;
use App\Services\SettingsService;
use App\Services\Sms\OutboxService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Read access to the outbound SMS trail, plus a resend for the one case the
 * platform cannot fix by itself: a message the carrier could not deliver at the
 * time (handset off, out of coverage) but could deliver now.
 */
class SmsLogController extends Controller
{
    public function __construct(
        private readonly CsvExporter $csv,
        private readonly OutboxService $outbox,
        private readonly SettingsService $settings,
    ) {}

    /**
     * Whether this office's SMS log shows PINs, and whether that has any
     * effect: only the log driver honours it.
     */
    public function pinDisplay(): JsonResponse
    {
        return response()->json(['data' => [
            'show_pins' => $this->settings->showPinsInLog(),
            'gateway' => config('sms.gateway'),
            'applies' => config('sms.gateway') === 'log',
        ]]);
    }

    public function setPinDisplay(Request $request): JsonResponse
    {
        $data = $request->validate([
            'show_pins' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->settings->setShowPinsInLog((bool) $data['show_pins'], $request->user(), $data['note'] ?? null);
        $this->settings->flush();

        return $this->pinDisplay();
    }

    /**
     * Shared filtered query for `index()` and `export()`.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = SmsLog::query()->with(['voucher', 'farmer']);

        if ($search = $request->query('search')) {
            $like = '%'.$search.'%';
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($like, $op) {
                $q->where('recipient', $op, $like)
                    ->orWhere('message', $op, $like)
                    ->orWhere('message_id', $op, $like)
                    ->orWhereHas('voucher', fn ($v) => $v->where('voucher_code', $op, $like))
                    ->orWhereHas('farmer', fn ($f) => $f
                        ->where('full_name', $op, $like)
                        ->orWhere('farmer_code', $op, $like));
            });
        }

        if ($status = $request->query('delivery_status')) {
            $query->where('delivery_status', $status);
        }
        if ($template = $request->query('template_code')) {
            $query->where('template_code', $template);
        }
        if ($gateway = $request->query('gateway')) {
            $query->where('gateway', $gateway);
        }
        if ($from = $request->query('from')) {
            $query->where('created_at', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $query->where('created_at', '<=', $to);
        }

        $sort = $request->query('sort', '-created_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $allowedSorts = ['created_at', 'delivered_at', 'delivery_status', 'recipient'];

        return in_array($column, $allowedSorts, true)
            ? $query->orderBy($column, $direction)
            : $query->latest('created_at');
    }

    /**
     * Paginated, filterable index. `?all=1` returns every row.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->filteredQuery($request);

        if ($request->boolean('all')) {
            return SmsLogResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return SmsLogResource::collection($query->paginate($perPage));
    }

    public function show(SmsLog $smsLog): SmsLogResource
    {
        return SmsLogResource::make($smsLog->load(['voucher', 'farmer']));
    }

    /**
     * Delivery totals for the notifications dashboard. Grouped rather than
     * counted per status so this stays one query as the log grows into the
     * millions of rows a national season produces.
     */
    public function stats(Request $request): JsonResponse
    {
        $counts = $this->filteredQuery($request)
            ->reorder()
            ->select('delivery_status', DB::raw('count(*) as total'))
            ->groupBy('delivery_status')
            ->pluck('total', 'delivery_status');

        $byStatus = [];
        foreach (SmsDeliveryStatus::values() as $status) {
            $byStatus[$status] = (int) ($counts[$status] ?? 0);
        }

        $total = array_sum($byStatus);
        $delivered = $byStatus[SmsDeliveryStatus::DELIVERED->value];

        return response()->json([
            'data' => [
                'total' => $total,
                'by_status' => $byStatus,
                // Share of messages the carrier confirmed reached a handset.
                // This is the number that says whether citizen verification is
                // actually working, so it is computed here rather than left for
                // each client to derive differently.
                'delivery_rate' => $total > 0 ? round($delivered / $total * 100, 1) : null,
            ],
        ]);
    }

    /**
     * Send a fresh copy of a message the carrier failed to deliver.
     *
     * Only failed messages: re-sending a DELIVERED alert would tell a
     * beneficiary their voucher was redeemed twice, which is exactly the false
     * alarm this channel exists to prevent.
     *
     * The re-send goes through the outbox rather than straight to the gateway,
     * so the new attempt is queued, retried, and visible like any other — and
     * it re-renders from the current template, picking up any wording fix made
     * since the original went out.
     */
    public function resend(Request $request, SmsLog $smsLog): JsonResponse
    {
        if (! $smsLog->delivery_status?->isFailure()) {
            return response()->json([
                'message' => 'Only failed messages can be resent (current status: '
                    .($smsLog->delivery_status?->value ?? 'unknown').').',
            ], 422);
        }

        $original = OutboxMessage::query()
            ->where('provider_message_id', $smsLog->message_id)
            ->latest('created_at')
            ->first();

        if ($original === null) {
            // No outbox row means this was sent outside the normal path
            // (sms:test, or a message predating the outbox). There are no
            // variables to re-render from, so there is nothing to re-send.
            return response()->json([
                'message' => 'This message has no outbox record, so it cannot be re-sent automatically.',
            ], 422);
        }

        $copy = $this->outbox->requeue($original, $request->user());

        return response()->json([
            'message' => 'Message re-queued for delivery.',
            'data' => ['outbox_message_id' => $copy->getKey()],
        ], 202);
    }

    /**
     * Stream the filtered log as CSV — mirrors what is on screen.
     */
    public function export(Request $request): StreamedResponse
    {
        Auditor::log('export.notifications', null, ['filters' => $request->query()], module: 'notifications');

        return $this->csv->stream($this->filteredQuery($request), [
            'Sent at' => fn (SmsLog $l) => $l->created_at,
            'Recipient' => fn (SmsLog $l) => $l->recipient,
            'Farmer' => fn (SmsLog $l) => $l->farmer?->full_name,
            'Farmer code' => fn (SmsLog $l) => $l->farmer?->farmer_code,
            'Voucher code' => fn (SmsLog $l) => $l->voucher?->voucher_code,
            'Template' => fn (SmsLog $l) => $l->template_code,
            'Gateway' => fn (SmsLog $l) => $l->gateway,
            'Delivery status' => fn (SmsLog $l) => $l->delivery_status?->value,
            'Provider status' => fn (SmsLog $l) => $l->status,
            'Failure reason' => fn (SmsLog $l) => $l->failure_reason,
            'Delivered at' => fn (SmsLog $l) => $l->delivered_at,
            'Cost' => fn (SmsLog $l) => $l->cost,
            'Message' => fn (SmsLog $l) => $l->message,
        ], 'sms-log-'.now()->format('Y-m-d'));
    }
}
