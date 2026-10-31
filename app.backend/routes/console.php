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
