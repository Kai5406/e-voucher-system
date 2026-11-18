<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The database's own lock between offices (Postgres row-level security).
 *
 * The app already filters every office table by the office being worked in.
 * This is the second lock on the same door: if one query in the code forgets
 * the filter, the database still returns only the current office's rows.
 *
 * How it applies:
 * - The office being worked in is the session setting `app.tenant_id`. Empty
 *   means system level (sign-in, webhooks): every row, as in the app.
 * - The app's login, `evoucher`, is a superuser, and a superuser is never
 *   checked. So web requests switch to `evoucher_app`, a role that cannot log
 *   in and cannot skip the check (SET ROLE, see AppServiceProvider). That is
 *   turned on with DB_ROW_SECURITY_ROLE=evoucher_app.
 * - Migrations, the queue, the scheduler and pg_dump stay as `evoucher`, so
 *   backups and deploys work exactly as before.
 */
return new class extends Migration
{
    private const ROLE = 'evoucher_app';

    private const POLICY = 'office_isolation';

    /** A copy of Tenancy::TABLES as it was when this ran. */
    private const TABLES = [
        'groups', 'farmers', 'seasons', 'packages', 'package_items', 'vouchers',
        'agro_dealers', 'redemptions', 'audit_events', 'sms_logs',
        'message_templates', 'outbox_messages', 'import_batches',
        'import_batch_errors', 'beneficiary_roster', 'farmer_fingerprints',
        'system_settings', 'voucher_recalibrations', 'voucher_code_history',
        'verification_tickets', 'voucher_sheet_prints', 'remote_capture_stations',
        'remote_capture_pairings', 'remote_capture_requests', 'voucher_pins',
        'recapture_permits', 'farmer_revisions',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $this->createRole();

        $rule = "(coalesce(current_setting('app.tenant_id', true), '') = '' "
            ."OR tenant_id = nullif(current_setting('app.tenant_id', true), '')::uuid)";

        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement('DROP POLICY IF EXISTS '.self::POLICY." ON {$table}");
            DB::statement('CREATE POLICY '.self::POLICY." ON {$table} USING {$rule} WITH CHECK {$rule}");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TABLES as $table) {
            DB::statement('DROP POLICY IF EXISTS '.self::POLICY." ON {$table}");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
        // The role is left: dropping it while a session uses it would fail,
        // and it can do nothing the app's own login cannot.
    }

    /**
     * The role web requests work as. It owns nothing and can only read and
     * write rows; new tables made by later migrations are granted to it too.
     */
    private function createRole(): void
    {
        $role = self::ROLE;

        // Its own savepoint (a nested transaction): a refused statement
        // would otherwise spoil the whole migration's transaction.
        try {
            DB::transaction(fn () => $this->grantRole($role));
        } catch (Throwable $e) {
            // A login that may not make roles (some developer machines). The
            // rules still go on; nothing switches to the role, so nothing
            // changes until someone with the right makes it.
            Log::warning('Row security: the '.$role.' role was not made: '.$e->getMessage());
        }
    }

    private function grantRole(string $role): void
    {
        DB::statement(<<<SQL
            DO \$\$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$role}') THEN
                    CREATE ROLE {$role} NOLOGIN NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;
                END IF;
            END
            \$\$;
        SQL);
        DB::statement("GRANT USAGE ON SCHEMA public TO {$role}");
        DB::statement("GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$role}");
        DB::statement("GRANT USAGE, SELECT, UPDATE ON ALL SEQUENCES IN SCHEMA public TO {$role}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {$role}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO {$role}");
        DB::statement("GRANT {$role} TO CURRENT_USER");
    }
};
