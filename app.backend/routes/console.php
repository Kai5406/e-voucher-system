<?php

use App\Models\Voucher;
use App\Services\FoGroupService;
use App\Services\VoucherPinService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// One group per FO on PMU's list. Runs by itself after every committed
// roster import; this is for a list loaded before that existed.
Artisan::command('roster:fo-groups', function (FoGroupService $fos) {
    $result = $fos->ensureForRoster();
    $this->info("FO groups: {$result['created']} created, {$result['existing']} already there.");
})->purpose('Make one group per farmer organisation on the beneficiary list');

// Put the place links back on list rows that lost them, then on the FO
// groups. For the links the old re-seed nulled on every deploy (fixed
// 2026-11-01); safe to run any time, it only fills what is empty.
Artisan::command('roster:relink-places', function (FoGroupService $fos) {
    $rows = $fos->relinkPlaces();
    $this->info("List rows: {$rows['relinked']} relinked, {$rows['unresolved']} still without a place.");

    $groups = $fos->ensureForRoster();
    $this->info("FO groups: {$groups['created']} created, {$groups['existing']} refreshed.");
})->purpose('Restore district, EPA and section links on the beneficiary list and FO groups');

// Send PINs in bulk. For the day SMS goes live: while the log driver is in
// use nobody receives a PIN, so every open voucher needs a fresh one sent
// for real. --missing (default) covers vouchers with no PIN yet; --all
// replaces every open voucher's PIN. Dry run unless --commit.
Artisan::command('vouchers:issue-pins {--all : Replace every open voucher\'s PIN} {--commit : Actually send}', function (VoucherPinService $pins) {
    $query = Voucher::query()
        ->whereIn('status', ['ISSUED', 'PARTIALLY_REDEEMED'])
        ->when(! $this->option('all'), fn ($q) => $q->whereDoesntHave('pin'));

    $count = $query->count();

    if (! $this->option('commit')) {
        $this->info("Dry run: {$count} vouchers would get a new PIN. Add --commit to send.");

        return;
    }

    $sent = 0;
    $query->with('farmer')->chunkById(200, function ($vouchers) use ($pins, &$sent) {
        foreach ($vouchers as $voucher) {
            $pins->issue($voucher, null, $this->option('all') ? 'reissued' : 'allocated');
            $sent++;
        }
    });

    $this->info("{$sent} PINs issued and queued for SMS.");
})->purpose('Issue member PINs in bulk (dry run unless --commit)');
