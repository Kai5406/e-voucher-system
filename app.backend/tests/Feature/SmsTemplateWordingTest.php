<?php

use App\Services\Sms\MessageTemplateService;
use App\Support\Sms\SmsTriggerCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * The SMS name this programme by its own name, SAPP II (2026-11-03).
 */
uses(RefreshDatabase::class);

it('names SAPP II, not FISP, in every shipped template', function () {
    foreach (app(SmsTriggerCatalog::class)->codes() as $code) {
        expect(app(SmsTriggerCatalog::class)->defaultBodyFor($code) ?? '')->not->toContain('FISP');
    }
});

it('rewords a stored template only where nobody edited it', function () {
    app(MessageTemplateService::class)->sync();

    $old = 'Dear {farmer_name}, FISP voucher {voucher_code} has been cancelled and can no longer '
        .'be redeemed. Contact your extension officer for details.';
    DB::table('message_templates')->where('code', 'VOUCHER_CANCELLED')->update(['body' => $old]);
    DB::table('message_templates')->where('code', 'VOUCHER_ISSUED')->update(['body' => 'Edited by hand: FISP {voucher_code}']);

    $migration = require database_path('migrations/2026_11_03_130000_rename_fisp_to_sapp_in_sms_templates.php');
    $migration->up();

    expect(DB::table('message_templates')->where('code', 'VOUCHER_CANCELLED')->value('body'))->toContain('SAPP II voucher')
        ->and(DB::table('message_templates')->where('code', 'VOUCHER_ISSUED')->value('body'))->toBe('Edited by hand: FISP {voucher_code}');
});
