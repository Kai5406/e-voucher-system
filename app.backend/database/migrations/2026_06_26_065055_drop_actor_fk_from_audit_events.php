<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Decouple audit_events from the users FK.
 *
 * The original constraint `actor_id -> users.id nullOnDelete` was sensible
 * referentially but defeats the audit-trail intent: an investigator reading
 * the log a year later must still see *who* acted, even after the user has
 * been deleted. With the FK in place, deleting a user nulls out actor_id
 * across every event they ever produced — wiping their fingerprints.
 *
 * The audit table is intentionally append-only and decoupled. We drop the FK
 * (and its automatic nullOnDelete behaviour) but keep the column. The
 * controller's `serialize()` already reconstructs a fallback actor block
 * from the denormalized `actor_role` + `actor_id` columns when the user
 * relation is missing — that path is the steady state now, not the edge case.
 */
return new class extends Migration
{
    public function up(): void
    {
        // SQLite (used by tests) drops foreign keys via a table rebuild that
        // Laravel only triggers when you call dropForeign with the column
        // name. Wrap in a hasColumn guard so a fresh install (no constraint
        // ever created) doesn't error.
        if (! Schema::hasColumn('audit_events', 'actor_id')) {
            return;
        }

        Schema::table('audit_events', function (Blueprint $table) {
            // Older PG installs name the constraint `audit_events_actor_id_foreign`;
            // dropForeign on the column accepts either. Try/catch so a fresh
            // install where the constraint never existed doesn't blow up.
            try {
                $table->dropForeign(['actor_id']);
            } catch (Throwable) {
                // No constraint to drop — this migration is then a no-op.
            }
        });

        // Re-add an index — the original FK gave us a free index on actor_id;
        // we want to keep that for the per-actor audit query.
        Schema::table('audit_events', function (Blueprint $table) {
            if (! self::indexExists('audit_events', 'audit_events_actor_id_index')) {
                $table->index('actor_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('audit_events', function (Blueprint $table) {
            try {
                $table->dropIndex(['actor_id']);
            } catch (Throwable) {
                // index might not exist — fine
            }
            $table->foreign('actor_id')
                ->references('id')->on('users')
                ->cascadeOnUpdate()->nullOnDelete();
        });
    }

    private static function indexExists(string $table, string $name): bool
    {
        try {
            $driver = DB::connection()->getDriverName();
            if ($driver === 'sqlite') {
                $rows = DB::select("PRAGMA index_list({$table})");

                return collect($rows)->contains(fn ($r) => ($r->name ?? null) === $name);
            }

            // pgsql / mysql
            return ! empty(DB::select(
                'SELECT 1 FROM pg_indexes WHERE indexname = ? LIMIT 1',
                [$name],
            ));
        } catch (Throwable) {
            return false;
        }
    }
};
