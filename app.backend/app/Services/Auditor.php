<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Audit-trail service. Call `Auditor::log(...)` from service classes (and
 * occasionally controllers for things that don't have a service) at the moment
 * an action is performed. Quiet on failure — auditing must never block the
 * actual operation.
 *
 * Subject is polymorphic. `subject_label` is denormalized so the audit row
 * remains human-readable even if the subject is later deleted. Actor role and
 * session ID are denormalized for the same reason — investigators reading the
 * log a year later should not need a join to know who acted in what capacity.
 *
 * For "what changed" detail on updates, prefer `Auditor::logChange(...)` over
 * a raw `log(...)`: it produces a structured `{old, new}` diff in `meta.changes`
 * that the UI renders as Stakeholder's "old → new" table.
 */
class Auditor
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function log(
        string $action,
        ?Model $subject = null,
        array $meta = [],
        ?User $actor = null,
        string $outcome = AuditEvent::OUTCOME_SUCCESS,
        ?string $module = null,
    ): void {
        try {
            $actor ??= Auth::user();
            $request = app('request');

            // A sign-in is audited before any office is set. A person in one
            // office is filed there, so the office's trail shows their
            // sign-ins; a person in two is filed as system until they choose.
            $office = Tenancy::id() ?? self::onlyOfficeOf($actor);

            Tenancy::runAs($office, fn () => AuditEvent::create([
                'action' => $action,
                'outcome' => $outcome,
                'module' => $module ?? self::moduleFromAction($action),
                'actor_id' => $actor?->getKey(),
                'session_id' => self::sessionIdFor($actor),
                'actor_role' => self::primaryRoleFor($actor),
                'subject_type' => $subject ? $subject::class : null,
                'subject_id' => $subject?->getKey(),
                'subject_label' => self::labelFor($subject),
                'meta' => empty($meta) ? null : $meta,
                'ip' => $request?->ip(),
                'user_agent' => substr((string) $request?->userAgent(), 0, 255) ?: null,
                // Set here, not left to the column's `useCurrent()` default.
                //
                // That default is `CURRENT_TIMESTAMP`, which Postgres renders
                // in the session timezone, while Laravel writes every other
                // timestamp in UTC. On a machine set to Africa/Johannesburg
                // that put every audit row two hours ahead of the record it
                // was describing. An audit log that disagrees with the thing
                // it audits is worse than no audit log: it is read as true.
                //
                // The connection now pins the session to UTC as well. This
                // line is the second lock on the same door, because the one
                // table that must never drift is this one.
                'created_at' => now(),
            ]));
        } catch (\Throwable) {
            // Swallow — never let auditing break a business operation.
        }
    }

    /**
     * Per-request snapshot store: `model_class:id => original attributes
     * captured at `track()` time`. Cleared at the end of each request lifecycle
     * (the Auditor never reaches across requests because the array is
     * re-initialised when the class is autoloaded for a new PHP-FPM worker
     * cycle, and within a request we proactively unset entries after use).
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $originalSnapshots = [];

    /**
     * Snapshot a model's current attributes BEFORE `fill()` / `save()` so a
     * later `logChange()` can build a real old → new diff. Eloquent's
     * `syncOriginal()` runs inside `save()` and erases the prior values, so
     * the caller MUST capture before mutating.
     *
     * Non-clobbering: if a snapshot for this model already exists in the same
     * request (e.g. a service called `track()` and an observer then re-tracked
     * the same already-mutated instance), the original snapshot wins. Without
     * this guard the second `track()` would overwrite the pristine values
     * with mutated ones, and `logChange()` would record an empty / wrong diff.
     */
    public static function track(Model $model): void
    {
        $key = self::snapshotKeyFor($model);
        if ($key !== null && ! isset(self::$originalSnapshots[$key])) {
            self::$originalSnapshots[$key] = $model->getOriginal();
        }
    }

    /**
     * Log an Eloquent update with a structured field-level diff in
     * `meta.changes`. Call AFTER `save()`. Requires `track()` to have been
     * called BEFORE mutation: post-save `getOriginal()` equals the new values
     * (Eloquent calls `syncOriginal()` on save), so without a pre-save
     * snapshot we cannot recover the old values and the diff would lie.
     *
     * When no snapshot exists, we log the action without a `changes` block
     * rather than emit `old === new` noise rows.
     *
     * @param  array<int, string>|null  $only  whitelist of fields to include in
     *                                         the diff (drop secrets / noise).
     *                                         null = every changed attribute.
     * @param  array<string, mixed>  $extraMeta  merged into `meta` alongside the
     *                                           `changes` block.
     */
    public static function logChange(
        string $action,
        Model $model,
        ?array $only = null,
        array $extraMeta = [],
        ?User $actor = null,
    ): void {
        if (! $model->wasChanged()) {
            self::releaseSnapshot($model);

            return; // No diff to record — skip rather than emit a noise row.
        }

        $key = self::snapshotKeyFor($model);
        if ($key === null || ! isset(self::$originalSnapshots[$key])) {
            // No pre-save snapshot — we can't honestly build a diff. Log the
            // action so the audit trail still records WHO/WHAT, but drop the
            // changes block (better an incomplete row than a wrong one).
            self::releaseSnapshot($model);
            self::log($action, $model, $extraMeta, $actor);

            return;
        }

        $original = self::$originalSnapshots[$key];
        $changed = $model->getChanges();
        $diff = [];
        foreach ($changed as $field => $newValue) {
            if ($only !== null && ! in_array($field, $only, true)) {
                continue;
            }
            if (in_array($field, self::REDACTED_FIELDS, true)) {
                $diff[$field] = ['old' => '••••', 'new' => '••••'];

                continue;
            }
            $diff[$field] = [
                'old' => $original[$field] ?? null,
                'new' => $newValue,
            ];
        }
        self::releaseSnapshot($model);
        if (empty($diff)) {
            return;
        }

        self::log($action, $model, array_merge($extraMeta, ['changes' => $diff]), $actor);
    }

    private static function snapshotKeyFor(Model $model): ?string
    {
        $id = $model->getKey();
        if ($id === null) {
            return null;
        }

        return $model::class.':'.$id;
    }

    private static function releaseSnapshot(Model $model): void
    {
        $key = self::snapshotKeyFor($model);
        if ($key !== null) {
            unset(self::$originalSnapshots[$key]);
        }
    }

    /**
     * Fields whose old/new value must never be written to the audit log
     * (passwords, tokens, secrets). The fact a change happened is captured;
     * the value is masked.
     */
    private const REDACTED_FIELDS = [
        'password',
        'remember_token',
        'api_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    private static function labelFor(?Model $subject): ?string
    {
        if ($subject === null) {
            return null;
        }
        foreach (['name', 'full_name', 'shop_name', 'voucher_code', 'farmer_code', 'group_code', 'email'] as $attr) {
            $value = $subject->getAttribute($attr);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Snake-cased plural form of the action's first segment.
     * `farmer.updated` → `farmers`, `admin_unit.region_created` → `admin_units`.
     */
    private static function moduleFromAction(string $action): ?string
    {
        $prefix = explode('.', $action, 2)[0] ?? null;
        if (! $prefix) {
            return null;
        }
        $map = [
            'farmer' => 'farmers',
            'group' => 'groups',
            'voucher' => 'vouchers',
            'role' => 'roles',
            'user' => 'users',
            'dealer' => 'dealers',
            'redemption' => 'redemptions',
            'package' => 'packages',
            'season' => 'seasons',
            'admin_unit' => 'admin_units',
            'auth' => 'auth',
            'export' => 'exports',
        ];

        return $map[$prefix] ?? $prefix;
    }

    private static function onlyOfficeOf(?User $actor): ?string
    {
        if ($actor === null) {
            return null;
        }

        $offices = $actor->tenants()->pluck('tenants.id');

        return $offices->count() === 1 ? $offices->first() : null;
    }

    /**
     * Sanctum personal-access-token ID of the request, if any. Falls back to
     * the session driver's session ID when running under web auth (tests). The
     * point is a stable identifier the investigator can group by.
     */
    private static function sessionIdFor(?User $actor): ?string
    {
        if ($actor === null) {
            return null;
        }
        try {
            $token = method_exists($actor, 'currentAccessToken') ? $actor->currentAccessToken() : null;
            if ($token && isset($token->id)) {
                return 'tok:'.$token->id;
            }
        } catch (\Throwable) {
            // Falls through to the request-session fallback below.
        }

        try {
            if (app('request')->hasSession()) {
                return 'sess:'.substr(app('request')->session()->getId(), 0, 56);
            }
        } catch (\Throwable) {
            // No session bound — nothing to capture.
        }

        return null;
    }

    private static function primaryRoleFor(?User $actor): ?string
    {
        if ($actor === null) {
            return null;
        }
        try {
            if (method_exists($actor, 'getRoleNames')) {
                $first = $actor->getRoleNames()->first();

                return is_string($first) ? $first : null;
            }
        } catch (\Throwable) {
            // Spatie not booted, or roles not loaded — fall through to null.
        }

        return null;
    }
}
