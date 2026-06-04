<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Audit-trail service. Call `Auditor::log(...)` from service classes (and
 * occasionally controllers for things that don't have a service) at the moment
 * an action is performed. Quiet on failure — auditing must never block the
 * actual operation.
 *
 * Subject is polymorphic. `subject_label` is denormalized so the audit row
 * remains human-readable even if the subject is later deleted.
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
    ): void {
        try {
            $actor ??= Auth::user();
            $request = app('request');

            AuditEvent::create([
                'action' => $action,
                'actor_id' => $actor?->getKey(),
                'subject_type' => $subject ? $subject::class : null,
                'subject_id' => $subject?->getKey(),
                'subject_label' => self::labelFor($subject),
                'meta' => empty($meta) ? null : $meta,
                'ip' => $request?->ip(),
                'user_agent' => substr((string) $request?->userAgent(), 0, 255) ?: null,
            ]);
        } catch (\Throwable) {
            // Swallow — never let auditing break a business operation.
        }
    }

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
}
