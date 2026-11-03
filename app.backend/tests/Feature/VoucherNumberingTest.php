<?php

use App\Enums\VoucherCodeFormat;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Package;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\Season;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherCodeHistory;
use App\Models\VoucherRecalibration;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PackageService;
use App\Services\PermissionsService;
use App\Services\SettingsService;
use App\Services\VoucherLookupService;
use App\Services\VoucherNumberService;
use App\Services\VoucherRecalibrationService;
use App\Support\PermissionsCatalog;
use App\Support\Roster\RosterNormaliser;
use App\Support\VoucherFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Allocating a voucher sends an SMS. Nothing here is about SMS.
    Queue::fake();

    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();

    Season::create(['name' => '2025/26', 'year' => 2025, 'is_active' => true]);

    // Settings are cached for a minute. Without this a test that writes the
    // format reads the previous test's answer, which fails in a way that
    // looks like a logic bug rather than a cache.
    app(SettingsService::class)->flush();
});

/* ─────────────────────────── helpers ──────────────────────────────────── */

function numbersService(): VoucherNumberService
{
    return app(VoucherNumberService::class);
}

function numberingUser(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function numberingGroup(): Group
{
    // Looked up rather than cached in a static. RefreshDatabase rolls the
    // database back between tests but a static survives, so a cached model
    // would hand the next test an id that no longer exists - which surfaces
    // as a foreign key violation a long way from the cause.
    $existing = Group::query()->where('name', 'Chipalato')->first();

    return $existing ?? (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Chipalato',
        'type' => 'CLUB',
        'max_members' => 200,
    ]));
}

function numberingFarmer(string $name = 'Lemson Ziwa'): Farmer
{
    return (new FarmerService)->create([
        'group_id' => numberingGroup()->id,
        'full_name' => $name,
        'national_id' => 'NID-'.uniqid(),
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 40,
        'household_size' => 4,
        'validation_status' => 'VALIDATED',
    ]);
}

function numberingPackage(string $type = 'FERTILIZER'): Package
{
    $existing = Package::query()->where('type', $type)->first();

    return $existing ?? (new PackageService)->create([
        'season_id' => Season::query()->where('is_active', true)->value('id'),
        'name' => $type.' Pack',
        'type' => $type,
        'items' => [['input_name' => 'NPK', 'unit' => 'kg', 'quantity' => 50]],
    ]);
}

/**
 * A voucher with a code we choose, built directly.
 *
 * Direct rather than through VoucherService because these tests are about what
 * happens to a code that already exists - including codes in shapes the
 * allocator would never produce, which is exactly the situation a
 * recalibration has to cope with.
 */
function numberingVoucher(
    Farmer $farmer,
    string $code,
    string $status = 'ISSUED',
    ?VoucherCodeFormat $format = null,
): Voucher {
    $package = numberingPackage();

    return Voucher::create([
        'voucher_code' => $code,
        'season_id' => $package->season_id,
        'package_id' => $package->id,
        'package_type' => $package->type,
        'covers_fertilizer' => true,
        'covers_seeds' => false,
        'covers_pesticides' => false,
        'farmer_id' => $farmer->getKey(),
        'group_id' => $farmer->group_id,
        'status' => $status,
        'issued_at' => now(),
        'voucher_code_format' => $format,
    ]);
}

/**
 * A roster line as the importer would leave it.
 *
 * @param  array<string, mixed>  $overrides
 */
function numberingLine(string $name, ?string $nid = null, array $overrides = []): RosterEntry
{
    static $row = 2;

    // farmer_id is deliberately NOT mass-assignable on RosterEntry - binding a
    // line to a person goes through RosterMatchService, which audits it. So it
    // is set after creation here rather than passed in, and a test that passes
    // it as an override silently gets an unbound line.
    $farmerId = $overrides['farmer_id'] ?? null;
    unset($overrides['farmer_id']);

    $line = RosterEntry::create(array_merge([
        'source_file' => 'SAPP_II.xlsx',
        'source_sheet' => 'Mzimba South',
        'source_row' => $row++,
        'source_fo_code' => 'MZS014',
        'source_fo_name' => 'Chipalato',
        'source_serial' => str_pad((string) $row, 4, '0', STR_PAD_LEFT),
        'source_name' => $name,
        'source_national_id' => $nid,
        'search_name' => RosterNormaliser::name($name),
        'search_national_id' => RosterNormaliser::nationalId($nid),
        'national_id_well_formed' => RosterNormaliser::nationalIdWellFormed(
            RosterNormaliser::nationalId($nid)
        ),
        'gender' => 'M',
    ], $overrides));

    if ($farmerId !== null) {
        $line->farmer_id = $farmerId;
        $line->save();
    }

    return $line;
}

/* ─────────────────────────── the format toggle ────────────────────────── */

it('starts on random codes, which is the safe default', function () {
    expect(app(SettingsService::class)->voucherCodeFormat())
        ->toBe(VoucherCodeFormat::RANDOM);
});

it('falls back to random rather than failing on a nonsense setting', function () {
    app(SettingsService::class)->set(SettingsService::VOUCHER_CODE_FORMAT, 'SPIRALLING');

    // A bad setting must not stop allocations. It must quietly produce safe
    // codes while somebody fixes the setting.
    expect(app(SettingsService::class)->voucherCodeFormat())
        ->toBe(VoucherCodeFormat::RANDOM);
});

it('remembers a format change and says who made it', function () {
    $user = numberingUser();

    app(SettingsService::class)->setVoucherCodeFormat(
        VoucherCodeFormat::SEQUENTIAL,
        $user,
        'PMU insisted',
    );
    app(SettingsService::class)->flush();

    expect(app(SettingsService::class)->voucherCodeFormat())
        ->toBe(VoucherCodeFormat::SEQUENTIAL);

    $this->assertDatabaseHas('system_settings', [
        'key' => SettingsService::VOUCHER_CODE_FORMAT,
        'value' => 'SEQUENTIAL',
        'updated_by_id' => $user->getKey(),
    ]);
});

it('knows which format is guessable, because that changes what is safe', function () {
    expect(VoucherCodeFormat::SEQUENTIAL->isGuessable())->toBeTrue()
        ->and(VoucherCodeFormat::RANDOM->isGuessable())->toBeFalse()
        ->and(VoucherCodeFormat::SEQUENTIAL->canPreGenerate())->toBeTrue()
        ->and(VoucherCodeFormat::RANDOM->canPreGenerate())->toBeFalse();
});

/* ─────────────────────────── sequential generation ────────────────────── */

it('numbers an FO in PMU\'s own order so a reprint is stable', function () {
    numberingLine('Charlie', null, ['source_serial' => '0003']);
    numberingLine('Alpha', null, ['source_serial' => '0001']);
    numberingLine('Bravo', null, ['source_serial' => '0002']);

    numbersService()->generateForFo('MZS014', dryRun: false);

    $byName = RosterEntry::query()->pluck('voucher_code', 'source_name');

    // The same input file must always produce the same numbers, or a reprint
    // would silently renumber everybody.
    expect($byName['Alpha'])->toBe('MZS014-0001')
        ->and($byName['Bravo'])->toBe('MZS014-0002')
        ->and($byName['Charlie'])->toBe('MZS014-0003');
});

it('changes nothing on a dry run', function () {
    numberingLine('Alpha');

    $result = numbersService()->generateForFo('MZS014', dryRun: true);

    expect($result['numbered'])->toBe(1)
        ->and($result['first'])->toBe('MZS014-0001')
        ->and(RosterEntry::query()->whereNotNull('voucher_code')->count())->toBe(0);
});

it('extends the sequence when PMU sends more lines later', function () {
    numberingLine('Alpha');
    numbersService()->generateForFo('MZS014', dryRun: false);

    numberingLine('Bravo');
    $second = numbersService()->generateForFo('MZS014', dryRun: false);

    // Not a restart. Alpha keeps 0001 because Alpha's sheet is already printed.
    expect($second['first'])->toBe('MZS014-0002')
        ->and(RosterEntry::query()->where('source_name', 'Alpha')->value('voucher_code'))
        ->toBe('MZS014-0001');
});

it('takes the next position from the highest used, not from a count', function () {
    numberingLine('Alpha');
    numberingLine('Bravo');
    numbersService()->generateForFo('MZS014', dryRun: false);

    // Alpha is deleted. A count would now say 1 and hand Charlie 0002, which
    // Bravo already holds.
    RosterEntry::query()->where('source_name', 'Alpha')->delete();

    numberingLine('Charlie');
    numbersService()->generateForFo('MZS014', dryRun: false);

    expect(RosterEntry::query()->where('source_name', 'Charlie')->value('voucher_code'))
        ->toBe('MZS014-0003');
});

it('keeps FOs in separate sequences', function () {
    numberingLine('Alpha');
    numberingLine('Beta', null, ['source_fo_code' => 'BLK001']);

    numbersService()->generateForFo('MZS014', dryRun: false);
    numbersService()->generateForFo('BLK001', dryRun: false);

    expect(RosterEntry::query()->where('source_name', 'Alpha')->value('voucher_code'))
        ->toBe('MZS014-0001')
        ->and(RosterEntry::query()->where('source_name', 'Beta')->value('voucher_code'))
        ->toBe('BLK001-0001');
});

it('refuses to run off the end of the configured width', function () {
    config(['vouchers.sequence_padding' => 1]);

    numberingLine('Alpha');
    numberingLine('Bravo');
    numberingLine('Charlie');
    // Nine fit at one digit; the tenth does not.
    for ($i = 0; $i < 8; $i++) {
        numberingLine('Filler'.$i);
    }

    $result = numbersService()->generateForFo('MZS014', dryRun: false);

    // Widening silently would produce numbers that do not line up with the
    // ones already printed; wrapping would produce two of the same number.
    expect($result['numbered'])->toBe(9)
        ->and($result['problems'])->not->toBeEmpty()
        ->and($result['problems'][0])->toContain('Ran out of sequence numbers');
});

it('skips a number that something else already holds', function () {
    // A voucher already carries exactly the string the generator is about to
    // produce — an older numbering scheme, or a hand-typed code.
    $farmer = numberingFarmer();
    numberingVoucher($farmer, 'MZS014-0001');

    numberingLine('Alpha');
    $result = numbersService()->generateForFo('MZS014', dryRun: false);

    // The POSITION is skipped, not the person. Alpha still gets a number -
    // the next free one. Skipping the line instead would leave Alpha off the
    // printed sheet, which nobody notices until Alpha reaches a counter.
    expect($result['skipped'])->toBe(1)
        ->and($result['numbered'])->toBe(1)
        ->and($result['problems'][0])->toContain('already in use')
        ->and(RosterEntry::query()->where('source_name', 'Alpha')->value('voucher_code'))
        ->toBe('MZS014-0002');
});

it('will not reissue a code that was retired', function () {
    $farmer = numberingFarmer();
    $voucher = numberingVoucher($farmer, 'V-SOMEOLD1');

    VoucherCodeHistory::create([
        'voucher_id' => $voucher->getKey(),
        'code' => 'MZS014-0001',
        'retired_at' => now(),
    ]);

    // A retired code still resolves to its old voucher for ever. Handing it to
    // somebody else would make one code mean two people, and at a counter
    // there would be no way to tell which.
    expect(numbersService()->isCodeFree('MZS014-0001'))->toBeFalse();

    numberingLine('Alpha');
    numbersService()->generateForFo('MZS014', dryRun: false);

    expect(RosterEntry::query()->where('source_name', 'Alpha')->value('voucher_code'))
        ->toBe('MZS014-0002');
});

/* ─────────────────────────── allocation ───────────────────────────────── */

it('draws a random code when the programme is on random', function () {
    $farmer = numberingFarmer();

    $number = numbersService()->forAllocation($farmer);

    expect($number['format'])->toBe(VoucherCodeFormat::RANDOM)
        ->and($number['code'])->toStartWith('V-')
        ->and($number['from_roster'])->toBeFalse();
});

it('takes the number off the roster line when the programme is on sequential', function () {
    $farmer = numberingFarmer();
    numberingLine('Alpha', null, ['farmer_id' => $farmer->getKey()]);
    numbersService()->generateForFo('MZS014', dryRun: false);

    app(SettingsService::class)->setVoucherCodeFormat(VoucherCodeFormat::SEQUENTIAL);
    app(SettingsService::class)->flush();

    $number = numbersService()->forAllocation($farmer);

    // The number on the printed sheet and the number in the database are the
    // same number. That is the whole point of the format.
    expect($number['code'])->toBe('MZS014-0001')
        ->and($number['format'])->toBe(VoucherCodeFormat::SEQUENTIAL)
        ->and($number['from_roster'])->toBeTrue();
});

it('falls back to a random code rather than inventing a sequence', function () {
    // Enrolled in the field with no roster line — PMU's list has not reached
    // this person, or never will.
    $farmer = numberingFarmer();

    app(SettingsService::class)->setVoucherCodeFormat(VoucherCodeFormat::SEQUENTIAL);
    app(SettingsService::class)->flush();

    $number = numbersService()->forAllocation($farmer);

    // A sequential number invented on the spot looks identical to one
    // somebody printed, and the two must never be confusable. A validated
    // beneficiary is still entitled whatever the state of the spreadsheet.
    expect($number['code'])->toStartWith('V-')
        ->and($number['format'])->toBe(VoucherCodeFormat::RANDOM)
        ->and($number['from_roster'])->toBeFalse();
});

it('does not hand one printed number to two vouchers', function () {
    $farmer = numberingFarmer();
    numberingLine('Alpha', null, ['farmer_id' => $farmer->getKey()]);
    numbersService()->generateForFo('MZS014', dryRun: false);

    app(SettingsService::class)->setVoucherCodeFormat(VoucherCodeFormat::SEQUENTIAL);
    app(SettingsService::class)->flush();

    numberingVoucher($farmer, 'MZS014-0001');

    // The reserved number is taken. A second package for the same person draws
    // instead of duplicating.
    $number = numbersService()->forAllocation($farmer);

    expect($number['code'])->not->toBe('MZS014-0001')
        ->and($number['format'])->toBe(VoucherCodeFormat::RANDOM);
});

/* ─────────────────────────── lookup ───────────────────────────────────── */

it('finds a voucher by its current code', function () {
    $voucher = numberingVoucher(numberingFarmer(), 'V-ABCD2345');

    expect(app(VoucherLookupService::class)->find('V-ABCD2345')?->getKey())
        ->toBe($voucher->getKey());
});

it('finds a voucher by a code it used to carry', function () {
    $voucher = numberingVoucher(numberingFarmer(), 'MZS014-0001');
    VoucherCodeHistory::create([
        'voucher_id' => $voucher->getKey(),
        'code' => 'V-OLDCODE',
        'retired_at' => now(),
    ]);

    // Somebody is holding a printed sheet, an old SMS, or a number in a
    // notebook. The only acceptable answer is to serve them.
    expect(app(VoucherLookupService::class)->find('V-OLDCODE')?->getKey())
        ->toBe($voucher->getKey());
});

it('says when the code searched with is an old one', function () {
    $voucher = numberingVoucher(numberingFarmer(), 'MZS014-0001');
    VoucherCodeHistory::create([
        'voucher_id' => $voucher->getKey(),
        'code' => 'V-OLDCODE',
        'retired_at' => now(),
    ]);

    $lookup = app(VoucherLookupService::class);

    // Told rather than silently corrected, so a dealer can fix the paperwork
    // instead of leaving two numbers in circulation for ever.
    expect($lookup->isRetired('V-OLDCODE'))->toBeTrue()
        ->and($lookup->isRetired('MZS014-0001'))->toBeFalse();
});

it('treats a code the same however it was typed', function () {
    numberingVoucher(numberingFarmer(), 'MZS014-0001');

    // Read aloud, typed by hand, scanned. All the same code.
    expect(app(VoucherLookupService::class)->find('  mzs014-0001 '))->not->toBeNull();
});

it('returns nothing for a code nobody ever had', function () {
    expect(app(VoucherLookupService::class)->find('V-NOSUCH1'))->toBeNull()
        ->and(app(VoucherLookupService::class)->find(''))->toBeNull();
});

/* ─────────────────────────── recalibration ────────────────────────────── */

it('plans a renumbering without touching anything', function () {
    $farmer = numberingFarmer();
    numberingLine('Alpha', null, ['farmer_id' => $farmer->getKey()]);
    numbersService()->generateForFo('MZS014', dryRun: false);

    $voucher = numberingVoucher($farmer, 'V-ORIGINAL', 'ISSUED', VoucherCodeFormat::RANDOM);

    $plan = app(VoucherRecalibrationService::class)
        ->plan(VoucherCodeFormat::SEQUENTIAL);

    expect($plan->mode)->toBe(VoucherRecalibration::MODE_DRY_RUN)
        ->and($plan->vouchers_renumbered)->toBe(1)
        ->and($voucher->fresh()->voucher_code)->toBe('V-ORIGINAL')
        ->and(VoucherCodeHistory::count())->toBe(0);
});

it('renumbers and keeps the old number working', function () {
    $farmer = numberingFarmer();
    numberingLine('Alpha', null, ['farmer_id' => $farmer->getKey()]);
    numbersService()->generateForFo('MZS014', dryRun: false);

    $voucher = numberingVoucher($farmer, 'V-ORIGINAL', 'ISSUED', VoucherCodeFormat::RANDOM);

    app(VoucherRecalibrationService::class)
        ->apply(VoucherCodeFormat::SEQUENTIAL, null, numberingUser(), 'PMU changed their mind');

    expect($voucher->fresh()->voucher_code)->toBe('MZS014-0001');

    // The one rule that is not negotiable.
    expect(app(VoucherLookupService::class)->find('V-ORIGINAL')?->getKey())
        ->toBe($voucher->getKey());
});

it('moves the format setting only after the renumbering succeeds', function () {
    $farmer = numberingFarmer();
    numberingLine('Alpha', null, ['farmer_id' => $farmer->getKey()]);
    numbersService()->generateForFo('MZS014', dryRun: false);
    numberingVoucher($farmer, 'V-ANYOLD12');

    app(VoucherRecalibrationService::class)->apply(VoucherCodeFormat::SEQUENTIAL);
    app(SettingsService::class)->flush();

    expect(app(SettingsService::class)->voucherCodeFormat())
        ->toBe(VoucherCodeFormat::SEQUENTIAL);
});

it('leaves a redeemed voucher alone and says so', function () {
    $farmer = numberingFarmer();
    numberingLine('Alpha', null, ['farmer_id' => $farmer->getKey()]);
    numbersService()->generateForFo('MZS014', dryRun: false);

    $voucher = numberingVoucher($farmer, 'V-SPENT12', 'REDEEMED');

    $run = app(VoucherRecalibrationService::class)
        ->apply(VoucherCodeFormat::SEQUENTIAL);

    // The number is part of a completed transaction — in the redemption
    // record, the dealer's reconciliation, probably a government report.
    // Renumbering it would rewrite history to no purpose.
    expect($voucher->fresh()->voucher_code)->toBe('V-SPENT12')
        ->and($run->vouchers_renumbered)->toBe(0)
        ->and(implode(' ', $run->problems))->toContain('REDEEMED');
});

it('re-seals the QR payload, or the voucher fails its own check', function () {
    $farmer = numberingFarmer();
    numberingLine('Alpha', null, ['farmer_id' => $farmer->getKey()]);
    numbersService()->generateForFo('MZS014', dryRun: false);

    $voucher = numberingVoucher($farmer, 'V-ORIGINAL');
    $voucher->qr_payload = VoucherFingerprint::seal($voucher);
    $voucher->save();

    app(VoucherRecalibrationService::class)->apply(VoucherCodeFormat::SEQUENTIAL);

    // The payload carries the code inside a sealed claim set. A renumbered
    // voucher with its old seal would be refused at the counter as tampered.
    $fresh = $voucher->fresh()->load(['farmer', 'package.items', 'season']);
    expect(VoucherFingerprint::matches($fresh))->toBeTrue();
});

it('counts who has to be told, and lists them', function () {
    $farmer = numberingFarmer('Lemson Ziwa');
    numberingLine('Lemson Ziwa', null, ['farmer_id' => $farmer->getKey()]);
    numbersService()->generateForFo('MZS014', dryRun: false);

    // A sequential code exists in order to be printed, so an issued one is
    // treated as having left the building.
    numberingVoucher($farmer, 'MZS014-9999', 'ISSUED', VoucherCodeFormat::SEQUENTIAL);

    $run = app(VoucherRecalibrationService::class)
        ->apply(VoucherCodeFormat::RANDOM, null, numberingUser());

    expect($run->reprints_needed)->toBe(1)
        ->and($run->needsFollowUp())->toBeTrue();

    $report = app(VoucherRecalibrationService::class)->reprintReport($run);

    // "412 reprints needed" is a number nobody can act on. This is the list.
    expect($report)->toHaveCount(1)
        ->and($report[0]['fo_code'])->toBe('MZS014')
        ->and($report[0]['codes'][0]['farmer_name'])->toBe('Lemson Ziwa')
        ->and($report[0]['codes'][0]['old_code'])->toBe('MZS014-9999');
});

it('does not count a reprint for a number nobody ever saw', function () {
    $farmer = numberingFarmer();
    numberingLine('Alpha', null, ['farmer_id' => $farmer->getKey()]);
    numbersService()->generateForFo('MZS014', dryRun: false);

    numberingVoucher($farmer, 'V-NEVERSEN', 'ISSUED', VoucherCodeFormat::RANDOM);

    $run = app(VoucherRecalibrationService::class)
        ->apply(VoucherCodeFormat::SEQUENTIAL);

    // Random, never texted. Changing it costs nobody anything.
    expect($run->vouchers_renumbered)->toBe(1)
        ->and($run->reprints_needed)->toBe(0);
});

it('refuses to renumber somebody with no reserved number', function () {
    $farmer = numberingFarmer();
    $voucher = numberingVoucher($farmer, 'V-ORIGINAL');

    $run = app(VoucherRecalibrationService::class)
        ->apply(VoucherCodeFormat::SEQUENTIAL);

    // No roster line, so no printed number to move to. Skipped and reported
    // rather than given an invented sequence.
    expect($voucher->fresh()->voucher_code)->toBe('V-ORIGINAL')
        ->and($run->vouchers_renumbered)->toBe(0)
        ->and(implode(' ', $run->problems))->toContain('Could not find a new number');
});

it('keeps the dry run as evidence of what was approved', function () {
    $farmer = numberingFarmer();
    numberingLine('Alpha', null, ['farmer_id' => $farmer->getKey()]);
    numbersService()->generateForFo('MZS014', dryRun: false);
    numberingVoucher($farmer, 'V-ANYOLD12');

    app(VoucherRecalibrationService::class)->plan(VoucherCodeFormat::SEQUENTIAL);
    app(VoucherRecalibrationService::class)->apply(VoucherCodeFormat::SEQUENTIAL);

    expect(VoucherRecalibration::where('mode', VoucherRecalibration::MODE_DRY_RUN)->count())
        ->toBe(1)
        ->and(VoucherRecalibration::where('mode', VoucherRecalibration::MODE_APPLIED)->count())
        ->toBe(1);
});

/* ─────────────────────────── the API ──────────────────────────────────── */

it('reports where numbering stands', function () {
    numberingLine('Alpha');

    $response = actingAs(numberingUser('officer'))
        ->getJson('/api/v1/voucher-numbering')
        ->assertOk();

    expect($response->json('data.format'))->toBe('RANDOM')
        ->and($response->json('data.roster_unnumbered'))->toBe(1)
        ->and($response->json('meta.formats'))->toHaveCount(3); // RANDOM, SEQUENTIAL, PROVIDED
});

it('lets an admin change the format but says nothing else changed', function () {
    $response = actingAs(numberingUser('admin'))
        ->postJson('/api/v1/voucher-numbering/format', [
            'format' => 'SEQUENTIAL',
            'note' => 'PMU insisted',
        ])
        ->assertOk();

    // The next question is always "so are the old ones renumbered?" and the
    // answer has to be in the response, not in a doc.
    expect($response->json('meta.existing_vouchers_unchanged'))->toBeTrue()
        ->and($response->json('data.format'))->toBe('SEQUENTIAL');
});

it('will not let an officer change the format', function () {
    actingAs(numberingUser('officer'))
        ->postJson('/api/v1/voucher-numbering/format', ['format' => 'SEQUENTIAL'])
        ->assertForbidden();
});

it('defaults generation to a dry run', function () {
    numberingLine('Alpha');

    $response = actingAs(numberingUser('admin'))
        ->postJson('/api/v1/voucher-numbering/generate', ['fo_code' => 'MZS014'])
        ->assertOk();

    // The easy call is the safe one.
    expect($response->json('meta.dry_run'))->toBeTrue()
        ->and(RosterEntry::query()->whereNotNull('voucher_code')->count())->toBe(0);
});

it('writes numbers when asked to', function () {
    numberingLine('Alpha');

    actingAs(numberingUser('admin'))
        ->postJson('/api/v1/voucher-numbering/generate', [
            'fo_code' => 'MZS014',
            'dry_run' => false,
        ])
        ->assertOk()
        ->assertJsonPath('meta.numbered', 1);

    expect(RosterEntry::query()->where('source_name', 'Alpha')->value('voucher_code'))
        ->toBe('MZS014-0001');
});

it('defaults a recalibration to a dry run too', function () {
    $response = actingAs(numberingUser('admin'))
        ->postJson('/api/v1/voucher-numbering/recalibrate', ['format' => 'SEQUENTIAL'])
        ->assertOk();

    expect($response->json('data.applied'))->toBeFalse()
        ->and($response->json('meta.retired_codes_still_work'))->toBeTrue();
});

it('demands a reason for a real recalibration', function () {
    actingAs(numberingUser('admin'))
        ->postJson('/api/v1/voucher-numbering/recalibrate', [
            'format' => 'SEQUENTIAL',
            'dry_run' => false,
        ])
        ->assertStatus(422);
});

it('grants the renumbering permission to nobody by default', function () {
    // The dangerous one. An admin has to hand it out on purpose.
    foreach (['officer', 'dealer', 'mne'] as $role) {
        expect(Role::findByName($role, 'web')->hasPermissionTo('voucher_numbering.recalibrate'))
            ->toBeFalse("role $role should not renumber vouchers");
    }
});

it('refuses an unauthenticated caller', function () {
    $this->getJson('/api/v1/voucher-numbering')->assertUnauthorized();
});
