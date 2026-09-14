<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A redemption is one input handed over, not one voucher.
 *
 * Until this, a redemption was the whole voucher: one row, `voucher_id`
 * unique, status straight to REDEEMED. PMU's rule is different on two counts.
 * A package can be configured so a farmer collects one input now and the rest
 * later — a bag of basal today, the top dressing when it is in stock. And
 * every input is its own transaction even when the whole package goes out in
 * one visit: three bags, three rows. Nothing is lumped.
 *
 * What changes, and what each change guards:
 *
 * - `packages.allows_partial_redemption`. Off by default: a package that was
 *   configured before this existed keeps behaving as it did.
 * - `redemptions` gains `package_item_id` plus a snapshot of the item's name,
 *   unit and quantity as they were when collected. `UNIQUE (voucher_id,
 *   package_item_id)` replaces the old unique on `voucher_id`: the same bag
 *   cannot be handed over twice, whatever two racing requests believe.
 * - Who collected. `collected_by` is FARMER or GROUP_LEADER, and for a leader
 *   `collected_by_farmer_id` names them. A leader collecting for a member is
 *   the programme's fallback when a farmer cannot be verified in person; it
 *   has to be a matter of record, not a note.
 * - `completes_voucher` marks the one row that handed over the last
 *   outstanding input, so "vouchers completed" is a count, not a replay.
 * - `client_reference` is the dealer app's idempotency key. Rows handed over
 *   in the same request share it; a retry gets them back instead of new ones.
 *
 * Rows that exist before this runs were whole-voucher redemptions. Each is
 * split into one row per item of the voucher's package, keeping the dealer,
 * user, channel and time of the original.
 *
 * The entitlement index on vouchers is rebuilt to count PARTIALLY_REDEEMED as
 * live, otherwise a half-collected voucher would stop blocking a second
 * allocation of the same entitlement.
 */
return new class extends Migration
{
    private const ENTITLEMENT_INDEX = 'vouchers_active_entitlement_unique';

    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table): void {
            $table->boolean('allows_partial_redemption')->default(false)->after('is_active');
        });

        Schema::table('redemptions', function (Blueprint $table): void {
            $table->dropUnique('redemptions_voucher_id_unique');
            $table->index('voucher_id');

            // Nullable only until the rows that predate this are split below.
            // Restrict, not cascade: a package item with goods handed over
            // against it is history and cannot quietly disappear.
            $table->foreignUuid('package_item_id')
                ->nullable()
                ->after('voucher_id')
                ->constrained('package_items')
                ->restrictOnDelete();
            $table->string('input_name', 120)->nullable()->after('package_item_id');
            $table->string('unit', 20)->nullable()->after('input_name');
            $table->decimal('quantity', 10, 2)->nullable()->after('unit');

            $table->string('collected_by', 16)->default('FARMER')->after('redeemed_by_user_id');
            $table->foreignUuid('collected_by_farmer_id')
                ->nullable()
                ->after('collected_by')
                ->constrained('farmers')
                ->nullOnDelete();
            $table->boolean('completes_voucher')->default(false)->after('collected_by_farmer_id');
            $table->string('client_reference', 64)->nullable()->after('completes_voucher');
            $table->index('client_reference');
        });

        $this->splitWholeVoucherRows();

        Schema::table('redemptions', function (Blueprint $table): void {
            $table->uuid('package_item_id')->nullable(false)->change();
            $table->string('input_name', 120)->nullable(false)->change();
            $table->string('unit', 20)->nullable(false)->change();
            $table->decimal('quantity', 10, 2)->nullable(false)->change();

            $table->unique(['voucher_id', 'package_item_id']);
        });

        $this->rebuildEntitlementIndex(['ISSUED', 'PARTIALLY_REDEEMED', 'REDEEMED']);
    }

    public function down(): void
    {
        $this->collapseToWholeVoucherRows();

        Schema::table('redemptions', function (Blueprint $table): void {
            $table->dropUnique(['voucher_id', 'package_item_id']);
            $table->dropIndex(['client_reference']);
            $table->dropConstrainedForeignId('collected_by_farmer_id');
            $table->dropConstrainedForeignId('package_item_id');
            $table->dropColumn([
                'input_name', 'unit', 'quantity',
                'collected_by', 'completes_voucher', 'client_reference',
            ]);
            $table->dropIndex(['voucher_id']);
            $table->unique('voucher_id');
        });

        Schema::table('packages', function (Blueprint $table): void {
            $table->dropColumn('allows_partial_redemption');
        });

        $this->rebuildEntitlementIndex(['ISSUED', 'REDEEMED']);
    }

    /**
     * One legacy row per voucher becomes one row per item of its package. The
     * first item reuses the row; the rest are copies with new ids. The last
     * one in package order carries `completes_voucher`, because a legacy row
     * only ever existed for a voucher collected in full.
     *
     * A voucher whose package has no items cannot be split honestly, so the
     * migration stops and says which row rather than inventing an input.
     */
    private function splitWholeVoucherRows(): void
    {
        $legacy = DB::table('redemptions')->whereNull('package_item_id')->orderBy('created_at')->get();

        foreach ($legacy as $row) {
            $items = DB::table('package_items')
                ->join('vouchers', 'vouchers.package_id', '=', 'package_items.package_id')
                ->where('vouchers.id', $row->voucher_id)
                ->orderBy('package_items.order')
                ->orderBy('package_items.created_at')
                ->get(['package_items.id', 'package_items.input_name', 'package_items.unit', 'package_items.quantity']);

            if ($items->isEmpty()) {
                throw new RuntimeException(sprintf(
                    'Redemption %s is for voucher %s whose package has no items; it cannot be split into '
                    .'one transaction per input. Add the items to the package (or remove the row) and migrate again.',
                    $row->id,
                    $row->voucher_id,
                ));
            }

            $last = $items->count() - 1;

            foreach ($items as $i => $item) {
                $values = [
                    'package_item_id' => $item->id,
                    'input_name' => $item->input_name,
                    'unit' => $item->unit,
                    'quantity' => $item->quantity,
                    'completes_voucher' => $i === $last,
                ];

                if ($i === 0) {
                    DB::table('redemptions')->where('id', $row->id)->update($values);

                    continue;
                }

                DB::table('redemptions')->insert(array_merge((array) $row, $values, [
                    'id' => (string) Str::orderedUuid(),
                ]));
            }
        }
    }

    /**
     * The reverse: keep one row per voucher (the earliest) and drop the rest,
     * so the old unique on `voucher_id` can come back.
     */
    private function collapseToWholeVoucherRows(): void
    {
        // Postgres has no MIN() over uuid, so the first-per-voucher pick is
        // done here; ids are ordered uuids, so "lowest" is "earliest".
        $keep = DB::table('redemptions')
            ->orderBy('id')
            ->get(['id', 'voucher_id'])
            ->unique('voucher_id')
            ->pluck('id')
            ->all();

        DB::table('redemptions')->whereNotIn('id', $keep)->delete();
    }

    /**
     * Same shape as the index's own migration, with the status list spelled
     * out here rather than read from a constant: a migration has to do the
     * same thing every time it runs, whatever the code says later.
     *
     * @param  list<string>  $statuses
     */
    private function rebuildEntitlementIndex(array $statuses): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS '.self::ENTITLEMENT_INDEX);

        $list = implode(', ', array_map(static fn (string $s): string => "'".$s."'", $statuses));

        DB::statement(
            'CREATE UNIQUE INDEX '.self::ENTITLEMENT_INDEX.' ON vouchers (farmer_id, season_id, package_type) '
            .'WHERE status IN ('.$list.')'
        );
    }
};
