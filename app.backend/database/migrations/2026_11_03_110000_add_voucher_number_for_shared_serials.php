<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The printed voucher number, apart from the code that identifies a voucher.
 *
 * PMU's list gives two members one serial (BLK001-0001), and that serial is
 * the voucher number they are told. Each member still has their own package,
 * so their own voucher; `voucher_code` stays unique per voucher and the
 * shared number lives here. Under the PROVIDED format a member's code is the
 * serial plus their place in the pair (BLK001-0001/1, /2); under RANDOM and
 * SEQUENTIAL the number is simply the code.
 *
 * Not unique, on purpose: it is the one column two vouchers share.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->string('voucher_number', 40)->nullable()->after('voucher_code')->index();
        });

        Schema::table('beneficiary_roster', function (Blueprint $table) {
            $table->string('voucher_number', 40)->nullable()->after('voucher_code')->index();
        });

        DB::table('vouchers')->whereNull('voucher_number')->update(['voucher_number' => DB::raw('voucher_code')]);
        DB::table('beneficiary_roster')->whereNotNull('voucher_code')->update(['voucher_number' => DB::raw('voucher_code')]);
    }

    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropIndex(['voucher_number']);
            $table->dropColumn('voucher_number');
        });

        Schema::table('beneficiary_roster', function (Blueprint $table) {
            $table->dropIndex(['voucher_number']);
            $table->dropColumn('voucher_number');
        });
    }
};
