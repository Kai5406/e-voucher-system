<?php

use App\Enums\VoucherCodeFormat;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Record which format each voucher's number is in.
 *
 * Not cosmetic. A renumbering run has to know what it is replacing, the
 * redemption path has to know whether this code is guessable, and a column of
 * codes in two formats with nothing saying which is which is a dataset nobody
 * can reason about a year from now.
 *
 * Existing rows are backfilled by shape rather than assumed: everything issued
 * before this migration came from the random generator and starts `V-`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->string('voucher_code_format', 20)->nullable();

            // Set when the number came off a pre-generated roster line rather
            // than being drawn at allocation. The difference matters for the
            // reprint report: a number that was printed on a sheet has already
            // left the building.
            $table->boolean('code_from_roster')->default(false);
        });

        // Backfill. `V-` is the random generator's prefix and has been since
        // the first voucher, so shape is a reliable signal here. Anything that
        // somehow does not match is left null rather than guessed at.
        DB::table('vouchers')
            ->where('voucher_code', 'like', 'V-%')
            ->update(['voucher_code_format' => VoucherCodeFormat::RANDOM->value]);
    }

    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropColumn(['voucher_code_format', 'code_from_roster']);
        });
    }
};
