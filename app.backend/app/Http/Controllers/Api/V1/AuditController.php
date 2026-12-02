<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AgroDealer;
use App\Models\AuditEvent;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Auditor;
use App\Services\CsvExporter;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Audit-log reader. Three flavours:
 *   - `index`       paginated, filterable feed
 *   - `forSubject`  per-subject feed used by the resource Activity tab
 *   - `stats`       cheap aggregate counts over the same filters as `index`
 *   - `export`      streamed CSV of the filtered set (audits itself)
 *
 * Filter parameters honoured by index/stats/export (all optional):
 *   - module, outcome, action, actor_id, subject_type, subject_id
 *   - search        free-text LIKE across subject_label / action / ip / actor name+email
 *   - created_from  ISO date or datetime — earliest event to include
 *   - created_to    ISO date or datetime — latest event to include (inclusive)
 *
 * `subject_type` accepts EITHER the short slug (`farmer`) or the FQCN — the
 * UI and the `forSubject` route both use the slug, so we accept both for
 * forgiveness.
 */
class AuditController extends Controller
{
    public function __construct(private readonly CsvExporter $csv) {}

    /**
     * Short-slug → FQCN map. The serializer emits the slug; index/stats/export
     * accept either for backwards compatibility.
     *
     * @var array<string, class-string>
     */
    private const TYPE_MAP = [
        'farmer' => Farmer::class,
        'voucher' => Voucher::class,
        'role' => Role::class,
        'user' => User::class,
        'group' => Group::class,
        'dealer' => AgroDealer::class,
    ];

    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        $events = $this->filteredQuery($request)
            ->with('actor:id,name,email')
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return response()->json([
            'data' => collect($events->items())->map(fn (AuditEvent $e) => $this->serialize($e))->all(),
            'meta' => [
                'current_page' => $events->currentPage(),
                'per_page' => $events->perPage(),
                'total' => $events->total(),
                'last_page' => $events->lastPage(),
            ],
        ]);
    }

    public function forSubject(Request $request, string $type, string $id): JsonResponse
    {
        $class = self::TYPE_MAP[$type] ?? null;
        abort_unless($class, 404);

        $events = AuditEvent::query()
            ->with('actor:id,name,email')
            ->where('subject_type', $class)
            ->where('subject_id', $id)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return response()->json([
            'data' => $events->map(fn (AuditEvent $e) => $this->serialize($e))->values()->all(),
        ]);
    }

    /**
     * Aggregate counts honouring the same filter set as `index`. Lets the UI
     * show TRUE totals (not just "on this page") without paginating the
     * underlying rows.
     */
    public function stats(Request $request): JsonResponse
    {
        $base = $this->filteredQuery($request);

        $total = (clone $base)->count();
        $success = (clone $base)->where('outcome', AuditEvent::OUTCOME_SUCCESS)->count();
        $failure = (clone $base)->where('outcome', AuditEvent::OUTCOME_FAILURE)->count();
        $actors = (clone $base)->whereNotNull('actor_id')->distinct('actor_id')->count('actor_id');

        return response()->json([
            'data' => [
                'total' => $total,
                'success' => $success,
                'failure' => $failure,
                'distinct_actors' => $actors,
            ],
        ]);
    }

    /**
     * Stream the filtered audit set as CSV. Logs an `export.audit` event
     * itself — investigators should see who pulled the trail.
     */
    public function export(Request $request): StreamedResponse
    {
        Auditor::log('export.audit', null, ['filters' => $request->query()]);

        $query = $this->filteredQuery($request)->with('actor:id,name,email');

        return $this->csv->stream($query, [
            'Timestamp' => fn (AuditEvent $e) => $e->created_at?->toIso8601String(),
            'Outcome' => fn (AuditEvent $e) => $e->outcome,
            'Module' => fn (AuditEvent $e) => $e->module,
            'Action' => fn (AuditEvent $e) => $e->action,
            'Actor name' => fn (AuditEvent $e) => $e->actor?->name,
            'Actor email' => fn (AuditEvent $e) => $e->actor?->email,
            'Actor role' => fn (AuditEvent $e) => $e->actor_role,
            'Actor ID' => fn (AuditEvent $e) => $e->actor_id,
            'Session ID' => fn (AuditEvent $e) => $e->session_id,
            'Subject type' => fn (AuditEvent $e) => $e->subject_type ? class_basename($e->subject_type) : null,
            'Subject ID' => fn (AuditEvent $e) => $e->subject_id,
            'Subject label' => fn (AuditEvent $e) => $e->subject_label,
            'IP' => fn (AuditEvent $e) => $e->ip,
            'User agent' => fn (AuditEvent $e) => $e->user_agent,
            'Meta' => fn (AuditEvent $e) => $e->meta ? json_encode($e->meta) : null,
        ], 'audit-events-'.now()->format('Y-m-d'));
    }

    /**
     * One builder shared by index, stats, and export so they stay coherent.
     */
    /**
     * This office's events, plus the ones filed under no office by a person
     * who works here.
     *
     * A person in two offices signs in, and out, before choosing one, so
     * those rows carry no office. Scoped by office alone, every office hid
     * them, and the sign-ins of the people who move between offices were
     * seen by nobody. A person who does not work here stays hidden.
     */
    private function officeEvents(): Builder
    {
        $officeId = Tenancy::id();
        if ($officeId === null) {
            return AuditEvent::query();
        }

        return AuditEvent::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where(fn (Builder $q) => $q
                ->where('tenant_id', $officeId)
                ->orWhere(fn (Builder $none) => $none
                    ->whereNull('tenant_id')
                    ->whereIn('actor_id', DB::table('tenant_user')->where('tenant_id', $officeId)->select('user_id'))));
    }

    private function filteredQuery(Request $request): Builder
    {
        $query = $this->officeEvents()
            ->when($request->query('action'), fn ($q, $action) => $q->where('action', $action))
            ->when($request->query('actor_id'), fn ($q, $id) => $q->where('actor_id', $id))
            ->when($request->query('module'), fn ($q, $m) => $q->where('module', $m))
            ->when($request->query('outcome'), fn ($q, $o) => $q->where('outcome', $o))
            ->when($request->query('subject_id'), fn ($q, $id) => $q->where('subject_id', $id));

        if ($type = $request->query('subject_type')) {
            $class = self::TYPE_MAP[$type] ?? $type;
            $query->where('subject_type', $class);
        }

        if ($from = $request->query('created_from')) {
            try {
                $query->where('created_at', '>=', Carbon::parse($from));
            } catch (\Throwable) {
                // Bad date string — ignore filter rather than 500.
            }
        }
        if ($to = $request->query('created_to')) {
            try {
                $query->where('created_at', '<=', Carbon::parse($to));
            } catch (\Throwable) {
                // ditto
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like, $op) {
                $q->where('subject_label', $op, $like)
                    ->orWhere('action', $op, $like)
                    ->orWhere('module', $op, $like)
                    ->orWhere('ip', $op, $like)
                    ->orWhere('actor_role', $op, $like)
                    ->orWhereHas('actor', fn ($q2) => $q2
                        ->where('name', $op, $like)
                        ->orWhere('email', $op, $like));
            });
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(AuditEvent $event): array
    {
        $subjectSlug = $event->subject_type
            ? (array_flip(self::TYPE_MAP)[$event->subject_type] ?? class_basename($event->subject_type))
            : null;

        // When the actor user has been deleted, the relation is null but
        // the denormalized columns survive. Reconstruct an actor block so
        // the investigator still sees ID + role + a "(deleted user)" name.
        $actor = $event->actor
            ? [
                'id' => $event->actor->id,
                'name' => $event->actor->name,
                'email' => $event->actor->email,
                'role' => $event->actor_role,
            ]
            : ($event->actor_id
                ? [
                    'id' => $event->actor_id,
                    'name' => '(deleted user)',
                    'email' => null,
                    'role' => $event->actor_role,
                ]
                : null);

        return [
            'id' => $event->id,
            'action' => $event->action,
            'outcome' => $event->outcome,
            'module' => $event->module,
            'actor' => $actor,
            'session_id' => $event->session_id,
            'subject_type' => $subjectSlug,
            'subject_id' => $event->subject_id,
            'subject_label' => $event->subject_label,
            'meta' => $event->meta,
            'ip' => $event->ip,
            'user_agent' => $event->user_agent,
            'created_at' => $event->created_at?->toIso8601String(),
        ];
    }
}
