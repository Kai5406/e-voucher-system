<?php

use App\Services\FoGroupService;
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
