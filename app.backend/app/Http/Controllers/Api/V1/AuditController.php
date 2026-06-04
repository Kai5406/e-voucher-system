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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Audit-log reader. Two flavours:
 *   - `index` lists recent events with simple filters (paginated).
 *   - `forSubject` lists events for one subject — used by the per-resource
 *     "Activity" tab on the frontend.
 */
class AuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 25);
        $perPage = max(1, min(100, $perPage));

        $events = AuditEvent::query()
            ->with('actor:id,name,email')
            ->when($request->query('action'), fn ($q, $action) => $q->where('action', $action))
            ->when($request->query('actor_id'), fn ($q, $id) => $q->where('actor_id', $id))
            ->when($request->query('subject_type'), fn ($q, $t) => $q->where('subject_type', $t))
            ->when($request->query('subject_id'), fn ($q, $id) => $q->where('subject_id', $id))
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
        // The frontend sends short type slugs ("farmer", "voucher", "role")
        // — map them to the FQCN we actually store.
        $typeMap = [
            'farmer' => Farmer::class,
            'voucher' => Voucher::class,
            'role' => Role::class,
            'user' => User::class,
            'group' => Group::class,
            'dealer' => AgroDealer::class,
        ];
        $class = $typeMap[$type] ?? null;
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
     * @return array<string, mixed>
     */
    private function serialize(AuditEvent $event): array
    {
        return [
            'id' => $event->id,
            'action' => $event->action,
            'actor' => $event->actor ? [
                'id' => $event->actor->id,
                'name' => $event->actor->name,
                'email' => $event->actor->email,
            ] : null,
            'subject_type' => $event->subject_type ? class_basename($event->subject_type) : null,
            'subject_id' => $event->subject_id,
            'subject_label' => $event->subject_label,
            'meta' => $event->meta,
            'ip' => $event->ip,
            'created_at' => $event->created_at?->toIso8601String(),
        ];
    }
}
