<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The issue and cancellation SMS said "FISP voucher"; this programme is SAPP
 * II. The template sync only creates missing rows, so the stored wording is
 * changed here — and only where it is still exactly the shipped default. A
 * row somebody edited in the builder is theirs, and is left alone.
 */
return new class extends Migration
{
    private const CHANGES = [
        'VOUCHER_ISSUED' => [
            'Dear {farmer_name}, your FISP voucher is {voucher_code}. Entitlement: {entitlement}. '
                .'Present code {voucher_code} and your national ID at an accredited agro-dealer. '
                .'Not you? Report to your extension officer.',
            'Dear {farmer_name}, your SAPP II voucher is {voucher_code}. Entitlement: {entitlement}. '
                .'Present code {voucher_code} and your national ID at an accredited agro-dealer. '
                .'Not you? Report to your extension officer.',
        ],
        'VOUCHER_CANCELLED' => [
            'Dear {farmer_name}, FISP voucher {voucher_code} has been cancelled and can no longer '
                .'be redeemed. Contact your extension officer for details.',
            'Dear {farmer_name}, SAPP II voucher {voucher_code} has been cancelled and can no longer '
                .'be redeemed. Contact your extension officer for details.',
        ],
    ];

    public function up(): void
    {
        foreach (self::CHANGES as $code => [$old, $new]) {
            DB::table('message_templates')
                ->where('code', $code)
                ->where('body', $old)
                ->update(['body' => $new, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (self::CHANGES as $code => [$old, $new]) {
            DB::table('message_templates')
                ->where('code', $code)
                ->where('body', $new)
                ->update(['body' => $old, 'updated_at' => now()]);
        }
    }
};
