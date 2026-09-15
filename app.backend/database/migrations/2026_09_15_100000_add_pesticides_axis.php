<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pesticides become a third entitlement, and a package says what it covers.
 *
 * Until now the entitlement axes were fertilizer and seeds, and a COMBO meant
 * both — the rule was hard-coded on the type name. With pesticides in the
 * programme a combo can be any two or three of the axes, so the coverage has
 * to be stated rather than implied: three booleans on `packages`, copied onto
 * each voucher at allocation the way `package_type` already is.
 *
 * Existing rows are backfilled from their type: FERTILIZER and SEEDS cover
 * themselves, COMBO covers both — exactly what the code used to assume.
 *
 * The double-entitlement rule moves into the database properly. The old
 * index blocked the same *type* twice; it could not see that a COMBO and a
 * FERTILIZER voucher overlap. One partial unique index per axis can. The old
 * index stays as well: it still catches a row written with no coverage at all.
 */
return new class extends Migration
{
    private const ACTIVE = "'ISSUED', 'PARTIALLY_REDEEMED', 'REDEEMED'";

    private const AXES = ['fertilizer', 'seeds', 'pesticides'];

    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table): void {
            $table->boolean('covers_fertilizer')->default(false)->after('type');
            $table->boolean('covers_seeds')->default(false)->after('covers_fertilizer');
            $table->boolean('covers_pesticides')->default(false)->after('covers_seeds');
        });

        Schema::table('vouchers', function (Blueprint $table): void {
            $table->boolean('covers_fertilizer')->default(false)->after('package_type');
            $table->boolean('covers_seeds')->default(false)->after('covers_fertilizer');
            $table->boolean('covers_pesticides')->default(false)->after('covers_seeds');
        });

        foreach (['packages' => 'type', 'vouchers' => 'package_type'] as $tableName => $column) {
            DB::table($tableName)->whereIn($column, ['FERTILIZER', 'COMBO'])->update(['covers_fertilizer' => true]);
            DB::table($tableName)->whereIn($column, ['SEEDS', 'COMBO'])->update(['covers_seeds' => true]);
        }

        $this->refuseIfDoubleEntitled();

        $driver = Schema::getConnection()->getDriverName();
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            foreach (self::AXES as $axis) {
                DB::statement(
                    "CREATE UNIQUE INDEX vouchers_active_{$axis}_unique ON vouchers (farmer_id, season_id) "
                    ."WHERE covers_{$axis} AND status IN (".self::ACTIVE.')'
                );
            }
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            foreach (self::AXES as $axis) {
                DB::statement("DROP INDEX IF EXISTS vouchers_active_{$axis}_unique");
            }
        }

        Schema::table('vouchers', function (Blueprint $table): void {
            $table->dropColumn(['covers_fertilizer', 'covers_seeds', 'covers_pesticides']);
        });

        Schema::table('packages', function (Blueprint $table): void {
            $table->dropColumn(['covers_fertilizer', 'covers_seeds', 'covers_pesticides']);
        });
    }

    /**
     * The new indexes cannot be built over a farmer who already holds two
     * live vouchers on one axis. The code has refused that since the start,
     * so finding one means something wrote around it; say who, and stop.
     */
    private function refuseIfDoubleEntitled(): void
    {
        foreach (self::AXES as $axis) {
            $twice = DB::table('vouchers')
                ->select('farmer_id', 'season_id')
                ->where("covers_{$axis}", true)
                ->whereIn('status', ['ISSUED', 'PARTIALLY_REDEEMED', 'REDEEMED'])
                ->groupBy('farmer_id', 'season_id')
                ->havingRaw('COUNT(*) > 1')
                ->get();

            if ($twice->isNotEmpty()) {
                throw new RuntimeException(sprintf(
                    '%d farmer(s) hold more than one live %s voucher in a season (first: farmer %s, season %s). '
                    .'Cancel the duplicates and migrate again.',
                    $twice->count(),
                    $axis,
                    $twice->first()->farmer_id,
                    $twice->first()->season_id,
                ));
            }
        }
    }
};
