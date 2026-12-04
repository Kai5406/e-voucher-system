<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Which office (tenant) this request, job or command works for.
 *
 * One database holds every office. Each office's rows carry `tenant_id`, and
 * every model on the list below filters by the office set here, so code that
 * asks for "the farmers" only ever sees its own office's farmers.
 *
 * Nothing set means system level: sign-in, webhooks and maintenance commands.
 * Reads are then not filtered, and a row of an office table cannot be created
 * at all, because nobody can say whose it is.
 */
final class Tenancy
{
    /**
     * Every table whose rows belong to one office. Places, users and the
     * permission names are shared and are not on it.
     *
     * Kept in step with the migration that added the column, and read by the
     * validation rules (`exists:`, `unique:`) and by the raw-query helper.
     */
    public const TABLES = [
        'groups', 'farmers', 'seasons', 'packages', 'package_items', 'vouchers',
        'agro_dealers', 'redemptions', 'audit_events', 'sms_logs',
        'message_templates', 'outbox_messages', 'import_batches',
        'import_batch_errors', 'beneficiary_roster', 'farmer_fingerprints',
        'system_settings', 'voucher_recalibrations', 'voucher_code_history',
        'verification_tickets', 'voucher_sheet_prints', 'remote_capture_stations',
        'remote_capture_pairings', 'remote_capture_requests', 'voucher_pins',
        'recapture_permits', 'farmer_revisions', 'redemption_pair_passes',
        'suppliers', 'supplier_selling_points',
    ];

    /**
     * Rows that may be written with no office: what happens at sign-in, before
     * anyone has chosen one (the audit of the sign-in, the code sent by SMS).
     */
    public const SYSTEM_TABLES = ['audit_events', 'sms_logs', 'outbox_messages'];

    private static ?string $current = null;

    /** @var list<string|null> */
    private static array $stack = [];

    public static function id(): ?string
    {
        return self::$current;
    }

    public static function idOrFail(): string
    {
        return self::$current ?? throw new RuntimeException(
            'No office is chosen. Office data cannot be written without one.'
        );
    }

    public static function set(?string $tenantId): void
    {
        self::$current = $tenantId;
        self::syncRoles();
    }

    public static function forget(): void
    {
        self::$current = null;
        self::$stack = [];
        self::syncRoles();
    }

    /**
     * Work as another office for a moment, then go back, even on an error.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function runAs(?string $tenantId, callable $work): mixed
    {
        self::enter($tenantId);

        try {
            return $work();
        } finally {
            self::leave();
        }
    }

    /** Start working as an office, keeping the one before (for queued jobs). */
    public static function enter(?string $tenantId): void
    {
        self::$stack[] = self::$current;
        self::$current = $tenantId;
        self::syncRoles();
    }

    public static function leave(): void
    {
        self::$current = array_pop(self::$stack);
        self::syncRoles();
    }

    /**
     * Roles are given per office (Spatie "teams", keyed by `tenant_id`). The
     * office and the roles package always agree, so "is this person an
     * admin?" is answered for the office being worked in, never another.
     */
    private static function syncRoles(): void
    {
        if (app()->bound(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->setPermissionsTeamId(self::$current);
        }

        self::syncDatabase();
    }

    /** The connection the database lock is on, once a web request opens it. */
    private static ?Connection $locked = null;

    /**
     * Put the database lock (row-level security) on a connection: it works
     * as the given role and is told the office every time it changes.
     */
    public static function lockDatabase(Connection $connection, string $role): void
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $role) !== 1) {
            throw new RuntimeException("Not a role name: {$role}");
        }

        $connection->statement("SET ROLE {$role}");
        self::$locked = $connection;
        self::syncDatabase();
    }

    private static function syncDatabase(): void
    {
        self::$locked?->select("select set_config('app.tenant_id', ?, false)", [self::$current ?? '']);
    }

    public static function isTenantTable(string $table): bool
    {
        return in_array($table, self::TABLES, true);
    }

    /**
     * Tables looked up inside the office by `exists:` and `unique:` rules,
     * though their models have no automatic filter. Roles are per office, but
     * the roles package caches them across offices, so a filter on the model
     * would poison that cache.
     */
    public const LOOKUP_TABLES = ['roles'];

    public static function isOfficeLookupTable(string $table): bool
    {
        return self::isTenantTable($table) || in_array($table, self::LOOKUP_TABLES, true);
    }

    /**
     * `DB::table()` for an office table, filtered like the models are.
     *
     * Raw query-builder calls skip model scopes, so every one of them on an
     * office table goes through here.
     */
    public static function table(string $table, ?string $as = null): Builder
    {
        $query = DB::table($as ? "{$table} as {$as}" : $table);

        if (self::$current !== null && self::isTenantTable($table)) {
            $query->where(($as ?? $table).'.tenant_id', self::$current);
        }

        return $query;
    }

    /**
     * The office a command works for: the one named by its code, or the only
     * office when there is just one. With two offices and no code, it stops,
     * so a command never writes into an office nobody chose.
     */
    public static function resolveForConsole(?string $code): string
    {
        if ($code !== null && $code !== '') {
            return Tenant::query()->where('code', $code)->value('id')
                ?? throw new RuntimeException("No office has the code '{$code}'.");
        }

        $ids = Tenant::query()->pluck('id');

        if ($ids->count() !== 1) {
            throw new RuntimeException('There is more than one office. Say which with --office=<code>.');
        }

        return $ids->first();
    }

    /** The office row, for its name and brand. */
    public static function tenant(): ?Tenant
    {
        return self::$current === null ? null : Tenant::query()->find(self::$current);
    }
}
