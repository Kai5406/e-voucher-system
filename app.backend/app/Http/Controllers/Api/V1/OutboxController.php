<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OutboxMessageStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\OutboxMessageResource;
use App\Models\OutboxMessage;
use App\Services\Auditor;
use App\Services\CsvExporter;
use App\Services\Sms\MessageTemplateService;
use App\Services\Sms\OutboxService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The outbox as an operator sees it: what is queued, what is stuck, what died,
 * and the controls to do something about it.
 *
 * This exists because "did that farmer get their code?" is a question asked at
 * 6pm on a Friday by someone who cannot read a log file.
 */
class OutboxController extends Controller
{
    public function __construct(
        private readonly OutboxService $outbox,
        private readonly MessageTemplateService $templates,
        private readonly CsvExporter $csv,
    ) {}

    /**
     * Shared filtered query for `index()` and `export()`.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = OutboxMessage::query();

        if ($search = $request->query('search')) {
            $like = '%'.$search.'%';
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($like, $op) {
                $q->where('recipient', $op, $like)
                    ->orWhere('provider_message_id', $op, $like)
                    ->orWhere('error', $op, $like);
            });
        }

        if ($state = $request->query('state')) {
            $query->where('state', $state);
        }
        if ($code = $request->query('template_code')) {
            $query->where('template_code', $code);
        }
        if ($channel = $request->query('channel')) {
            $query->where('channel', $channel);
        }
        if ($type = $request->query('correlation_type')) {
            $query->where('correlation_type', $type);
        }
        if ($id = $request->query('correlation_id')) {
            $query->where('correlation_id', $id);
        }
        if ($from = $request->query('from')) {
            $query->where('created_at', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $query->where('created_at', '<=', $to);
        }

        // "Needs a human" — the default view an operator actually wants.
        if ($request->boolean('problems')) {
            $query->whereIn('state', OutboxMessageStatus::needingAttention());
        }

        $sort = $request->query('sort', '-created_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $allowed = ['created_at', 'sent_at', 'state', 'attempts', 'next_attempt_at'];

        return in_array($column, $allowed, true)
            ? $query->orderBy($column, $direction)
            : $query->latest('created_at');
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->filteredQuery($request);

        if ($request->boolean('all')) {
            return OutboxMessageResource::collection($query->get());
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return OutboxMessageResource::collection($query->paginate($perPage));
    }

    /**
     * One message, plus the body exactly as the recipient would receive it.
     *
     * Rendered on read rather than stored: the outbox keeps variables, not
     * prose, so a wording fix reaches messages that are still queued.
     */
    public function show(OutboxMessage $outboxMessage): JsonResponse
    {
        $body = $this->templates->renderTrigger(
            $outboxMessage->template_code,
            $outboxMessage->variables ?? [],
            $outboxMessage->language?->value,
        );

        return response()->json([
            'data' => [
                ...OutboxMessageResource::make($outboxMessage)->resolve(),
                'rendered_body' => $body,
                'rendered_error' => $body === null
                    ? 'No active template for this trigger — the message cannot be rendered.'
                    : null,
            ],
        ]);
    }

    /**
     * Counts by state, for the notifications dashboard.
     */
    public function stats(Request $request): JsonResponse
    {
        $counts = $this->filteredQuery($request)
            ->reorder()
            ->select('state', DB::raw('count(*) as total'))
            ->groupBy('state')
            ->pluck('total', 'state');

        $byState = [];
        foreach (OutboxMessageStatus::values() as $state) {
            $byState[$state] = (int) ($counts[$state] ?? 0);
        }

        return response()->json([
            'data' => [
                'total' => array_sum($byState),
                'by_state' => $byState,
                // The number an operator acts on: everything waiting on a human.
                'needs_attention' => array_sum(array_map(
                    static fn (string $state): int => $byState[$state],
                    OutboxMessageStatus::needingAttention(),
                )),
                // Broken beneficiary records, called out separately: these are
                // fixed on the farmer, not in the outbox, so they are a
                // different job from retrying a gateway failure.
                'unreachable' => $byState[OutboxMessageStatus::UNREACHABLE->value],
                'queued' => $byState[OutboxMessageStatus::PENDING->value]
                    + $byState[OutboxMessageStatus::SENDING->value],
                // Retired unsent because they were too old. Called out
                // separately because the count answers a question nothing
                // else on the page answers: has SMS been switched off, and
                // for how long. It is not a fault and not an action.
                'stale' => $byState[OutboxMessageStatus::STALE->value],
            ],
        ]);
    }

    /**
     * Put a dead message back in the queue.
     */
    public function retry(Request $request, OutboxMessage $outboxMessage): JsonResponse
    {
        if (! $outboxMessage->state->isManuallyRetryable()) {
            return response()->json([
                'message' => 'Only failed, exhausted, or cancelled messages can be retried (current state: '
                    .$outboxMessage->state->value.').',
            ], 422);
        }

        $this->outbox->retry($outboxMessage, $request->user());

        return response()->json([
            'message' => 'Message re-queued. It will go out on the next processor run.',
            'data' => OutboxMessageResource::make($outboxMessage->fresh()),
        ]);
    }

    /**
     * Send a fresh copy of a message that already went to the gateway.
     *
     * The outbox marks SENT when the gateway accepts a message; a carrier can
     * still report UNDELIVERED hours later. That attempt is genuinely over, so
     * reaching the beneficiary means a new message, not a retry of the old one.
     */
    public function resend(Request $request, OutboxMessage $outboxMessage): JsonResponse
    {
        $copy = $this->outbox->requeue($outboxMessage, $request->user());

        return response()->json([
            'message' => 'A fresh copy has been queued.',
            'data' => OutboxMessageResource::make($copy),
        ], 201);
    }

    /**
     * Withdraw a message that has not gone out yet.
     */
    public function cancel(Request $request, OutboxMessage $outboxMessage): JsonResponse
    {
        if ($outboxMessage->state === OutboxMessageStatus::SENT) {
            return response()->json([
                'message' => 'This message has already been sent and cannot be cancelled.',
            ], 422);
        }

        $this->outbox->cancel($outboxMessage, $request->user(), $request->input('reason'));

        return response()->json([
            'message' => 'Message cancelled.',
            'data' => OutboxMessageResource::make($outboxMessage->fresh()),
        ]);
    }

    /**
     * Re-queue every message currently needing attention.
     *
     * The realistic recovery after a gateway outage or an empty account: a few
     * hundred messages fail for one cause, the cause gets fixed, and clicking
     * retry three hundred times is not a plan.
     */
    public function retryFailed(Request $request): JsonResponse
    {
        $ids = OutboxMessage::query()
            ->whereIn('state', [
                OutboxMessageStatus::FAILED->value,
                OutboxMessageStatus::EXHAUSTED->value,
            ])
            ->pluck('id');

        if ($ids->isEmpty()) {
            return response()->json(['message' => 'Nothing needs retrying.', 'data' => ['requeued' => 0]]);
        }

        OutboxMessage::query()->whereIn('id', $ids)->update([
            'state' => OutboxMessageStatus::PENDING->value,
            'error' => null,
            'next_attempt_at' => null,
            'attempts' => 0,
            'updated_at' => now(),
        ]);

        Auditor::log('notification.bulk_requeued', null, [
            'count' => $ids->count(),
        ], $request->user(), module: 'notifications');

        return response()->json([
            'message' => $ids->count().' message(s) re-queued.',
            'data' => ['requeued' => $ids->count()],
        ]);
    }

    /**
     * Stream the filtered outbox as CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        Auditor::log('export.outbox', null, ['filters' => $request->query()], $request->user(), module: 'notifications');

        return $this->csv->stream($this->filteredQuery($request), [
            'Queued at' => fn (OutboxMessage $m) => $m->created_at,
            'Trigger' => fn (OutboxMessage $m) => $m->template_code,
            'Channel' => fn (OutboxMessage $m) => $m->channel?->value,
            'Recipient' => fn (OutboxMessage $m) => $m->recipient,
            'State' => fn (OutboxMessage $m) => $m->state->value,
            'Attempts' => fn (OutboxMessage $m) => $m->attempts,
            'Next attempt' => fn (OutboxMessage $m) => $m->next_attempt_at,
            'Sent at' => fn (OutboxMessage $m) => $m->sent_at,
            'Provider message ID' => fn (OutboxMessage $m) => $m->provider_message_id,
            'Error' => fn (OutboxMessage $m) => $m->error,
            'Correlation' => fn (OutboxMessage $m) => $m->correlation_type,
            'Correlation ID' => fn (OutboxMessage $m) => $m->correlation_id,
        ], 'outbox-'.now()->format('Y-m-d'));
    }
}
