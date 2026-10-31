<?php

use App\Enums\VerificationPolicy;
use App\Enums\VoucherCodeFormat;
use App\Models\AuditEvent;
use App\Models\Farmer;
use App\Models\Group;
use App\Models\Role;
use App\Models\RosterEntry;
use App\Models\Season;
use App\Models\User;
use App\Models\VoucherSheetPrint;
use App\Services\FarmerService;
use App\Services\GroupService;
use App\Services\PermissionsService;
use App\Services\SettingsService;
use App\Services\VoucherSheetService;
use App\Support\PermissionsCatalog;
use App\Support\Roster\RosterNormaliser;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'officer', 'dealer', 'mne'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    (new PermissionsService(new PermissionsCatalog))->seedDefaults();

    Season::firstOrCreate(
        ['name' => '2025/26'],
        ['year' => 2025, 'is_active' => true],
    );

    // Settings cache for a minute; without this a test reads the previous
    // test's format or policy, which looks like a logic bug.
    app(SettingsService::class)->flush();
});

/* ─────────────────────────── helpers ──────────────────────────────────── */

function sheets(): VoucherSheetService
{
    return app(VoucherSheetService::class);
}

function sheetUser(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * A roster line as the importer would leave it, optionally already numbered.
 *
 * @param  array<string, mixed>  $overrides
 */
function sheetLine(string $name, ?string $code = null, array $overrides = []): RosterEntry
{
    static $row = 2;
    static $serial = 1;

    $nid = $overrides['source_national_id'] ?? 'SH'.str_pad((string) $serial, 6, '0', STR_PAD_LEFT);

    return RosterEntry::create(array_merge([
        'source_file' => 'SAPP_II.xlsx',
        'source_sheet' => 'Mzimba South',
        'source_row' => $row++,
        'source_fo_code' => 'MZS014',
        'source_fo_name' => 'Chipalato',
        'source_district' => 'Mzimba',
        'source_epa' => 'Kazomba',
        'source_section' => 'Mphompha',
        'source_serial' => str_pad((string) $serial++, 4, '0', STR_PAD_LEFT),
        'source_name' => $name,
        'source_gender' => 'M',
        'source_national_id' => $nid,
        'search_name' => RosterNormaliser::name($name),
        'search_national_id' => RosterNormaliser::nationalId($nid),
        'national_id_well_formed' => true,
        'gender' => 'M',
        'voucher_code' => $code,
        'voucher_code_format' => $code !== null ? VoucherCodeFormat::SEQUENTIAL : null,
        'voucher_code_generated_at' => $code !== null ? now() : null,
    ], $overrides));
}

/** An FO with three numbered lines and one that never got a number. */
function sheetFixture(): void
{
    sheetLine('Lemson Ziwa', 'MZS014-0001');
    sheetLine('Grace Banda', 'MZS014-0002');
    sheetLine('Patrick Mhone', 'MZS014-0003');
    sheetLine('Esnart Chirwa', null);
}

function sheetGroup(): Group
{
    $existing = Group::query()->where('name', 'Chipalato')->first();

    return $existing ?? (new GroupService)->create(array_merge(testLocation(), [
        'name' => 'Chipalato',
        'type' => 'CLUB',
        'max_members' => 200,
    ]));
}

function sheetFarmer(string $name): Farmer
{
    return (new FarmerService)->create([
        'group_id' => sheetGroup()->id,
        'full_name' => $name,
        'national_id' => 'NID-'.uniqid(),
        'phone' => '0888123456',
        'gender' => 'M',
        'age' => 40,
        'household_size' => 4,
        'validation_status' => 'VALIDATED',
    ]);
}

/** Render the sheet template the way the controller does, and return the HTML. */
function renderSheet(string $foCode, ?User $actor = null, ?string $note = null): string
{
    ['sheet' => $sheet, 'print' => $print] = sheets()->print($foCode, $actor, $note, '10.0.0.9');

    $printedAt = $print->printed_at->timezone(config('app.display_timezone'));

    return view('reports.voucher-sheet', [
        'meta' => [
            'generated_at' => $printedAt->format('d M Y H:i'),
            'generated_by' => $print->printedBy?->name ?? 'system',
        ],
        'sheet' => $sheet,
        'print' => $print,
        'printedAt' => $printedAt,
        'subtitle' => 'Chipalato · Mzimba district',
        'watermark' => $print->reference().' · CONFIDENTIAL',
        'policyLine' => $sheet['verification_policy'] === VerificationPolicy::BIOMETRIC
            ? 'the beneficiary’s fingerprint'
            : 'the beneficiary’s fingerprint or their national ID card',
    ])->render();
}

/* ─────────────────────────── the index ────────────────────────────────── */

it('lists each FO with how many of its beneficiaries carry a number', function () {
    sheetFixture();

    $rows = sheets()->index();

    expect($rows)->toHaveCount(1);
    expect($rows[0]['fo_code'])->toBe('MZS014');
    expect($rows[0]['fo_name'])->toBe('Chipalato');
    expect($rows[0]['lines_total'])->toBe(4);
    expect($rows[0]['lines_numbered'])->toBe(3);
    expect($rows[0]['lines_unnumbered'])->toBe(1);
    expect($rows[0]['printable'])->toBeTrue();
    expect($rows[0]['prints'])->toBe(0);
});

it('marks an FO with no numbers as not printable', function () {
    sheetLine('Esnart Chirwa', null);

    $rows = sheets()->index();

    expect($rows[0]['lines_numbered'])->toBe(0);
    expect($rows[0]['printable'])->toBeFalse();
});

it('counts the prints an FO has already had', function () {
    sheetFixture();
    sheets()->print('MZS014', sheetUser(), null, '10.0.0.1');
    sheets()->print('MZS014', sheetUser(), 'Chairperson lost the first copy', '10.0.0.1');

    $rows = sheets()->index();

    expect($rows[0]['prints'])->toBe(2);
    expect($rows[0]['last_printed_at'])->not->toBeNull();
});

/* ─────────────────────────── composing the sheet ──────────────────────── */

it('puts the numbered lines in PMU’s own serial order', function () {
    // Created out of order on purpose. The sheet must still read in the order
    // of the file the FO was given, or a reprint reshuffles the register.
    sheetLine('Third', 'MZS014-0003', ['source_serial' => '0003']);
    sheetLine('First', 'MZS014-0001', ['source_serial' => '0001']);
    sheetLine('Second', 'MZS014-0002', ['source_serial' => '0002']);

    $sheet = sheets()->compose('MZS014');

    expect(array_column($sheet['rows'], 'name'))->toBe(['First', 'Second', 'Third']);
});

it('lists a beneficiary with no number instead of dropping them from the sheet', function () {
    sheetFixture();

    $sheet = sheets()->compose('MZS014');

    // The phase 2 bug worth not repeating was exactly this shape: somebody
    // left off the printed sheet with nothing on screen to say so.
    expect($sheet['rows'])->toHaveCount(3);
    expect($sheet['unnumbered_rows'])->toHaveCount(1);
    expect($sheet['unnumbered_rows'][0]['name'])->toBe('Esnart Chirwa');
    expect($sheet['totals']['lines_unnumbered'])->toBe(1);
});

it('reports the range of codes on the sheet', function () {
    sheetFixture();

    $sheet = sheets()->compose('MZS014');

    expect($sheet['first_code'])->toBe('MZS014-0001');
    expect($sheet['last_code'])->toBe('MZS014-0003');
});

it('says which lines have already met their person', function () {
    sheetFixture();
    $line = RosterEntry::query()->where('source_name', 'Lemson Ziwa')->firstOrFail();
    // farmer_id is not mass-assignable - binding goes through RosterMatchService.
    $line->farmer_id = sheetFarmer('Lemson Ziwa')->getKey();
    $line->save();

    $sheet = sheets()->compose('MZS014');

    expect($sheet['totals']['lines_enrolled'])->toBe(1);
    expect(collect($sheet['rows'])->firstWhere('name', 'Lemson Ziwa')['enrolled'])->toBeTrue();
    expect(collect($sheet['rows'])->firstWhere('name', 'Grace Banda')['enrolled'])->toBeFalse();
});

/* ─────────────────────────── refusals ─────────────────────────────────── */

it('refuses to print a sheet with an empty number column, and says what to do', function () {
    sheetLine('Esnart Chirwa', null);

    expect(fn () => sheets()->print('MZS014', sheetUser()))
        ->toThrow(RuntimeException::class, 'Generate numbers for this FO first');
});

it('refuses to print an FO that has no beneficiaries at all', function () {
    expect(fn () => sheets()->print('NOBODY', sheetUser()))
        ->toThrow(RuntimeException::class, 'No beneficiaries are on the roster');
});

it('writes no print record when it refuses', function () {
    sheetLine('Esnart Chirwa', null);

    try {
        sheets()->print('MZS014', sheetUser());
    } catch (RuntimeException) {
        // Expected.
    }

    expect(VoucherSheetPrint::query()->count())->toBe(0);
});

/* ─────────────────────────── the print record ─────────────────────────── */

it('records what was on the sheet, who printed it and from where', function () {
    sheetFixture();
    $user = sheetUser('officer');

    ['print' => $print] = sheets()->print('MZS014', $user, 'First issue', '41.70.1.9');

    expect($print->fo_code)->toBe('MZS014');
    expect($print->fo_name)->toBe('Chipalato');
    expect($print->lines_total)->toBe(4);
    expect($print->lines_numbered)->toBe(3);
    expect($print->lines_unnumbered)->toBe(1);
    expect($print->first_code)->toBe('MZS014-0001');
    expect($print->last_code)->toBe('MZS014-0003');
    expect($print->printed_by_id)->toBe($user->getKey());
    expect($print->printed_ip)->toBe('41.70.1.9');
    expect($print->note)->toBe('First issue');
    expect($print->reprint_number)->toBe(1);
});

it('copies the format and the verification policy in force onto the print', function () {
    sheetFixture();
    app(SettingsService::class)->setVoucherCodeFormat(VoucherCodeFormat::SEQUENTIAL, sheetUser());
    app(SettingsService::class)->flush();

    ['print' => $print] = sheets()->print('MZS014', sheetUser());

    // Tightening a rule later must not make an old print read as a breach of
    // the new one - same reason a redemption row copies its policy.
    expect($print->code_format)->toBe(VoucherCodeFormat::SEQUENTIAL);
    expect($print->verification_policy)->toBe(VerificationPolicy::SECOND_FACTOR->value);
});

it('counts reprints so two sheets of the same numbers can be told apart', function () {
    sheetFixture();

    ['print' => $first] = sheets()->print('MZS014', sheetUser());
    ['print' => $second] = sheets()->print('MZS014', sheetUser(), 'Chairperson lost the first copy');

    expect($first->reprint_number)->toBe(1);
    expect($second->reprint_number)->toBe(2);
    expect($first->reference())->not->toBe($second->reference());
});

it('gives each print a short reference drawn from its own id', function () {
    sheetFixture();

    ['print' => $print] = sheets()->print('MZS014', sheetUser());

    expect($print->reference())->toStartWith('PR-');
    expect($print->reference())->toHaveLength(11);
    // Derived, not stored, so there is one source of truth.
    expect($print->fresh()->reference())->toBe($print->reference());
});

/* ─────────────────────────── the audit row ────────────────────────────── */

it('audits every print, with the reference that is on the paper', function () {
    sheetFixture();
    $user = sheetUser('officer');

    ['print' => $print] = sheets()->print('MZS014', $user, null, '41.70.1.9');

    $event = AuditEvent::query()->where('action', 'voucher_sheet.printed')->firstOrFail();

    expect($event->actor_id)->toBe($user->getKey());
    expect($event->module)->toBe('voucher_numbering');
    expect($event->meta['reference'])->toBe($print->reference());
    expect($event->meta['fo_code'])->toBe('MZS014');
    expect($event->meta['reprint_number'])->toBe(1);
    expect($event->meta['lines_numbered'])->toBe(3);
});

it('audits the range of codes and not the codes themselves', function () {
    sheetFixture();

    sheets()->print('MZS014', sheetUser());

    $event = AuditEvent::query()->where('action', 'voucher_sheet.printed')->firstOrFail();

    // An audit row listing every number in an FO is a second copy of the
    // sheet, in a table more people can read than can print.
    expect($event->meta['code_range'])->toBe(['MZS014-0001', 'MZS014-0003']);
    expect(json_encode($event->meta))->not->toContain('MZS014-0002');
});

/* ─────────────────────────── what is on the paper ─────────────────────── */

it('prints every voucher number on the sheet', function () {
    sheetFixture();

    $html = renderSheet('MZS014', sheetUser('officer'));

    expect($html)->toContain('MZS014-0001');
    expect($html)->toContain('MZS014-0002');
    expect($html)->toContain('MZS014-0003');
    expect($html)->toContain('Lemson Ziwa');
});

it('says on the paper that a number is not a password', function () {
    sheetFixture();

    $html = renderSheet('MZS014', sheetUser('officer'));

    // The sheet is read by somebody who was in none of these conversations.
    expect($html)->toContain('A voucher number is not a password');
    expect($html)->toContain('national ID card');
});

it('carries the print reference and a watermark on the paper', function () {
    sheetFixture();
    $user = sheetUser('officer');

    ['print' => $print] = sheets()->print('MZS014', $user);
    $html = view('reports.voucher-sheet', [
        'meta' => ['generated_at' => 'now', 'generated_by' => $user->name],
        'sheet' => sheets()->compose('MZS014'),
        'print' => $print,
        'printedAt' => $print->printed_at->timezone(config('app.display_timezone')),
        'subtitle' => 'Chipalato',
        'watermark' => $print->reference().' · CONFIDENTIAL',
        'policyLine' => 'a fingerprint or an ID card',
    ])->render();

    expect($html)->toContain($print->reference());
    expect($html)->toContain('CONFIDENTIAL');
    expect($html)->toContain('class="watermark"');
    // e(), not the raw name. Blade escapes what it prints, so a factory name
    // with an apostrophe in it - O'Hara - reaches the page as O&#039;Hara and
    // this assertion failed on roughly one run in twenty.
    expect($html)->toContain(e($user->name));
});

it('prints the people who have no number in their own section', function () {
    sheetFixture();

    $html = renderSheet('MZS014', sheetUser('officer'));

    expect($html)->toContain('voucher number not yet issued');
    expect($html)->toContain('Esnart Chirwa');
    expect($html)->toContain('not issued');
});

it('tells the counter to check a fingerprint only, when that is the rule', function () {
    sheetFixture();
    app(SettingsService::class)->setVerificationPolicy(VerificationPolicy::BIOMETRIC, sheetUser());
    app(SettingsService::class)->flush();

    $html = renderSheet('MZS014', sheetUser('officer'));

    // A sheet that tells a counter to do less than the system will accept is
    // worse than no instruction at all.
    expect($html)->toContain('fingerprint');
    expect($html)->not->toContain('A voucher number is not a password. It proves the entitlement exists. It does not prove who is collecting it. Before anything is handed over, the counter must check the beneficiary’s fingerprint or their national ID card');
});

/* ─────────────────────────── the endpoints ────────────────────────────── */

it('lets an officer print a sheet', function () {
    sheetFixture();

    $response = actingAs(sheetUser('officer'))->get('/api/v1/voucher-sheets/MZS014/pdf');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect(VoucherSheetPrint::query()->count())->toBe(1);
});

it('does not let a dealer print a sheet of every number in an FO', function () {
    sheetFixture();

    actingAs(sheetUser('dealer'))
        ->get('/api/v1/voucher-sheets/MZS014/pdf')
        ->assertForbidden();

    expect(VoucherSheetPrint::query()->count())->toBe(0);
});

it('does not let an observer print one either', function () {
    sheetFixture();

    actingAs(sheetUser('mne'))
        ->get('/api/v1/voucher-sheets/MZS014/pdf')
        ->assertForbidden();
});

it('lets an observer read the index and the print history', function () {
    sheetFixture();
    sheets()->print('MZS014', sheetUser('officer'));

    actingAs(sheetUser('mne'))->getJson('/api/v1/voucher-sheets')->assertOk();
    actingAs(sheetUser('mne'))->getJson('/api/v1/voucher-sheets/prints')
        ->assertOk()
        ->assertJsonPath('meta.prints', 1);
});

it('previews a sheet without recording a print', function () {
    sheetFixture();

    actingAs(sheetUser('officer'))
        ->getJson('/api/v1/voucher-sheets/MZS014')
        ->assertOk()
        ->assertJsonPath('data.totals.lines_numbered', 3)
        ->assertJsonPath('meta.printable', true)
        ->assertJsonPath('meta.grants_nothing', true);

    expect(VoucherSheetPrint::query()->count())->toBe(0);
});

it('answers 404 for an FO nobody is on', function () {
    actingAs(sheetUser('officer'))
        ->getJson('/api/v1/voucher-sheets/NOBODY')
        ->assertNotFound();
});

it('refuses the print endpoint with a message the user can act on', function () {
    sheetLine('Esnart Chirwa', null);

    actingAs(sheetUser('officer'))
        ->getJson('/api/v1/voucher-sheets/MZS014/pdf')
        ->assertStatus(422)
        ->assertJsonPath('message', fn ($m) => str_contains((string) $m, 'Generate numbers for this FO first'));
});

it('keeps the prints route reachable instead of reading it as an FO code', function () {
    actingAs(sheetUser('officer'))
        ->getJson('/api/v1/voucher-sheets/prints')
        ->assertOk()
        ->assertJsonPath('meta.prints', 0);
});

it('needs a login', function () {
    getJson('/api/v1/voucher-sheets')->assertUnauthorized();
    getJson('/api/v1/voucher-sheets/MZS014/pdf')->assertUnauthorized();
});

/* ─────────────────────────── the permission ───────────────────────────── */

it('keeps printing a separate grant from reading the sheet on screen', function () {
    expect((new PermissionsCatalog)->allPermissions())
        ->toContain('voucher_numbering.print_sheet');

    $dealer = Role::query()->where('name', 'dealer')->firstOrFail();
    $mne = Role::query()->where('name', 'mne')->firstOrFail();
    $officer = Role::query()->where('name', 'officer')->firstOrFail();

    expect($dealer->hasPermissionTo('voucher_numbering.print_sheet'))->toBeFalse();
    expect($mne->hasPermissionTo('voucher_numbering.print_sheet'))->toBeFalse();
    expect($officer->hasPermissionTo('voucher_numbering.print_sheet'))->toBeTrue();
});

/* ─────────────────────── what reading the PDF caught ──────────────────── */

it('stamps the sheet with the local clock, not UTC', function () {
    sheetFixture();

    $html = renderSheet('MZS014', sheetUser('officer'));

    // Storage stays UTC. The paper does not: a sheet stamped two hours off the
    // clock beside it is a sheet nobody trusts.
    $local = now()->timezone(config('app.display_timezone'));
    // Both stamps: the one in the sheet header strip and the one in the print
    // reference block. They are the same minute and the same timezone.
    expect($html)->toContain('at '.$local->format('H:i'));
    expect($html)->toContain($local->format('d M Y H:i'));
    expect($html)->not->toContain(now()->format('d M Y H:i'));
    expect(config('app.display_timezone'))->not->toBe('UTC');
});

it('numbers the pages, so a missing page can be noticed', function () {
    sheetFixture();

    $html = renderSheet('MZS014', sheetUser('officer'));

    // The `<span class="pageNumber">` trick is wkhtmltopdf syntax and printed
    // a blank "Page  of " in DomPDF. CSS counters are what DomPDF resolves.
    expect($html)->toContain('counter(page)');
    expect($html)->toContain('counter(pages)');
});

it('puts the print reference in the page footer and no Blade leftovers', function () {
    sheetFixture();

    $html = renderSheet('MZS014', sheetUser('officer'));

    // `confidential@yield(...)` is not a directive position, so the literal
    // text "'footer_extra'" printed on every page of the first build.
    expect($html)->not->toContain('footer_extra');
    expect($html)->not->toContain('@yield');
    expect($html)->toContain('confidential');
});

it('says "this beneficiary" when only one person has no number', function () {
    sheetLine('Lemson Ziwa', 'MZS014-0001');
    sheetLine('Esnart Chirwa', null);

    $html = renderSheet('MZS014', sheetUser('officer'));

    expect($html)->toContain('This beneficiary is');
    expect($html)->not->toContain('These 1 beneficiaries');
});
