<?php

use App\Enums\RosterMatchState;
use App\Models\RosterEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Voucher;
use App\Services\BrandService;
use App\Services\FoGroupService;
use App\Services\RosterMatchService;
use App\Services\TenantService;
use App\Services\VoucherPinService;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Open an office: its own roles and SMS wording, nothing else. The people,
// season, packages and list are the office's to set up after.
Artisan::command('offices:create {code : Short code, such as ilsa} {name : The name shown, such as ILSA}', function (TenantService $offices) {
    $office = $offices->create((string) $this->argument('code'), (string) $this->argument('name'));
    $this->info("Office {$office->name} ({$office->code}) created: {$office->id}");
})->purpose('Open a new office (tenant) with its own roles');

// Let an existing person work in an office too. They then choose the office
// when they sign in. Their roles in other offices stay as they are.
Artisan::command('offices:add-user {email} {office : The office code} {--role=* : Their role(s) in that office}', function (TenantService $offices) {
    $user = User::query()->where('email', (string) $this->argument('email'))->first();
    $office = Tenant::query()->where('code', (string) $this->argument('office'))->first();

    if ($user === null || $office === null) {
        $this->error($user === null ? 'No user has that email.' : 'No office has that code.');

        return 1;
    }

    $roles = $this->option('role') ?: ['officer'];
    $offices->addUser($office, $user, $roles);
    $this->info("{$user->email} can now work in {$office->name} as ".implode(', ', $roles).'.');

    return 0;
})->purpose('Give a person access to an office, with roles in it');

// Set how an office looks, from the command line. Each option is optional;
// an empty value puts the default back.
Artisan::command('offices:brand {office : The office code}
    {--logo= : Path to the donor logo (PNG or JPG)}
    {--line= : The programme line, such as "Ministry of Agriculture · SAPP II · ILSA"}
    {--donor= : The donor name shown on pages and PDFs}
    {--primary= : Main colour, such as #003399}
    {--accent= : Accent colour, such as #FFCC00}', function (BrandService $brands) {
    $office = Tenant::query()->where('code', (string) $this->argument('office'))->first();

    if ($office === null) {
        $this->error('No office has that code.');

        return 1;
    }

    $fields = array_filter([
        'programme_line' => $this->option('line'),
        'donor_name' => $this->option('donor'),
        'primary_color' => $this->option('primary'),
        'accent_color' => $this->option('accent'),
    ], fn ($value) => $value !== null);

    if ($fields !== []) {
        $brands->update($office, $fields);
    }

    if (($logo = $this->option('logo')) !== null) {
        if (! is_file($logo)) {
            $this->error("No file at {$logo}.");

            return 1;
        }
        $brands->storeLogo($office, new UploadedFile($logo, basename($logo), null, null, true));
    }

    $this->info("Brand for {$office->name}: ".json_encode($brands->forOffice($office->fresh()), JSON_UNESCAPED_UNICODE));

    return 0;
})->purpose('Set an office\'s programme line, colours and donor logo');

// One group per FO on PMU's list. Runs by itself after every committed
// roster import; this is for a list loaded before that existed.
Artisan::command('roster:fo-groups {--office= : The office (code); needed when there are two}', function (FoGroupService $fos) {
    Tenancy::set(Tenancy::resolveForConsole($this->option('office')));
    $result = $fos->ensureForRoster();
    $this->info("FO groups: {$result['created']} created, {$result['existing']} already there.");
})->purpose('Make one group per farmer organisation on the beneficiary list');

// Put the place links back on list rows that lost them, then on the FO
// groups. For the links the old re-seed nulled on every deploy (fixed
// 2026-11-01); safe to run any time, it only fills what is empty.
Artisan::command('roster:relink-places {--office= : The office (code); needed when there are two}', function (FoGroupService $fos) {
    Tenancy::set(Tenancy::resolveForConsole($this->option('office')));
    $rows = $fos->relinkPlaces();
    $this->info("List rows: {$rows['relinked']} relinked, {$rows['unresolved']} still without a place.");

    $groups = $fos->ensureForRoster();
    $this->info("FO groups: {$groups['created']} created, {$groups['existing']} refreshed.");
})->purpose('Restore district, EPA and section links on the beneficiary list and FO groups');

// Send PINs in bulk. For the day SMS goes live: while the log driver is in
// use nobody receives a PIN, so every open voucher needs a fresh one sent
// for real. --missing (default) covers vouchers with no PIN yet; --all
// replaces every open voucher's PIN. Dry run unless --commit.
Artisan::command('vouchers:issue-pins {--all : Replace every open voucher\'s PIN} {--commit : Actually send} {--office= : The office (code); needed when there are two}', function (VoucherPinService $pins) {
    Tenancy::set(Tenancy::resolveForConsole($this->option('office')));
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

// PMU lines marked verified on a farmer who was deleted: before 2026-11-18
// deleting a farmer only nulled the link, so the line stayed MATCHED on
// nobody and no phone could verify against it again.
Artisan::command('roster:release-orphans {--commit : Actually release} {--office= : The office (code); needed when there are two}', function (RosterMatchService $matcher) {
    Tenancy::set(Tenancy::resolveForConsole($this->option('office')));
    $query = RosterEntry::query()->where('match_state', RosterMatchState::MATCHED)->whereNull('farmer_id');
    $count = $query->count();

    if (! $this->option('commit')) {
        $this->info("Dry run: {$count} PMU lines are verified on a deleted farmer. Add --commit to release them.");

        return;
    }

    $query->get()->each(fn (RosterEntry $line) => $matcher->unbind($line, null, 'Released: the farmer it was verified as had been deleted.'));
    $this->info("{$count} PMU lines released.");
})->purpose('Release PMU lines left verified on a deleted farmer (dry run unless --commit)');
