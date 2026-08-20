<?php

use App\Services\VoucherEligibilityService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A database backstop against issuing the same entitlement twice.
 *
 * {@see VoucherEligibilityService} is the real rule and knows that
 * a COMBO covers both axes. This index is narrower on purpose: it enforces only
 * the part a unique constraint can express — the same farmer, the same season,
 * the same package type, twice, while both are live.
 *
 * It exists because the service check is a read followed by a write. Two
 * allocations racing each other can both read "clear" and both insert; only the
 * database can arbitrate that, and a voucher is worth a bag of fertilizer.
 *
 * Partial, because CANCELLED must free the slot — that is the whole point of
 * cancelling. Written as raw DDL because Blueprint cannot express a WHERE
 * clause on an index; both PostgreSQL and SQLite support the syntax, so tests
 * carry the same constraint as production rather than a weaker imitation.
 */
return new class extends Migration
{
    private const NAME = 'vouchers_active_entitlement_unique';

    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            // MySQL has no partial indexes. Rather than ship a unique index that
            // would also collide on cancelled rows — quietly refusing a
            // re-allocation the rules allow — leave the service guard alone.
            return;
        }

        $statuses = implode(', ', array_map(
            static fn (string $status): string => "'".$status."'",
            VoucherEligibilityService::ACTIVE_STATUSES,
        ));

        DB::statement(
            'CREATE UNIQUE INDEX '.self::NAME.' ON vouchers (farmer_id, season_id, package_type) '
            .'WHERE status IN ('.$statuses.')'
        );
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS '.self::NAME);
        }
    }
};
