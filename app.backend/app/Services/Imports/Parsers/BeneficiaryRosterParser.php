<?php

namespace App\Services\Imports\Parsers;

use App\Enums\ImportErrorType;
use App\Models\District;
use App\Models\ExtensionPlanningArea;
use App\Models\RosterEntry;
use App\Models\Section;
use App\Services\Imports\CellValue;
use App\Services\Imports\FormatDetector;
use App\Services\Imports\HeaderMatcher;
use App\Services\Imports\ImportContext;
use App\Services\Imports\SpreadsheetReader;
use App\Support\Roster\RosterAliases;
use App\Support\Roster\RosterNormaliser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Loads PMU's official beneficiary list into the roster staging table.
 *
 * This parser breaks the habit of every other parser in the FISP pipeline it
 * came from, on purpose. Those parsers are strict: a bad row is rejected and
 * reported. This one has two rules instead:
 *
 *  1. **Never refuse a row.** The file is known-bad, and that is the whole
 *     reason enrolment doubles as data cleaning. A blank national ID, a
 *     seven-character one, "MISSING", a name typed into the ADD column — all
 *     imported, all reported as warnings. A row this parser dropped is a
 *     beneficiary nobody would go looking for in the field.
 *
 *  2. **Never repair a row.** The `source_*` columns keep the typo forever;
 *     normalised copies go in separate columns. Note especially what is NOT
 *     done here: the FISP system's BeneficiaryListCleaner pads a short
 *     national ID with X and mutates repeated ones so they import as distinct
 *     farmers. That is right there, where the serial is the identity and the
 *     ID is never read. It is wrong here, where a scanned ID card is about to
 *     tell us the true value. Inventing one would bury the real person.
 *
 * So every count on the batch is `created`/`updated`, never `skipped`, and
 * the row errors are all warnings. An operator reads them as a worklist, not
 * a rejection slip.
 */
class BeneficiaryRosterParser implements ImportParser
{
    /** Rows written per statement. */
    private const CHUNK = 500;

    /** @var array<string, string>|null district key => id */
    private ?array $districts = null;

    /** @var array<string, string>|null "DISTRICTID|EPAKEY" => id */
    private ?array $epas = null;

    /** @var array<string, string>|null "EPAID|SECTIONKEY" => id */
    private ?array $sections = null;

    /**
     * Counters the roster cares about, reported in the batch summary.
     *
     * @var array<string, int>
     */
    private array $tally = [
        'blank_name' => 0,
        'missing_national_id' => 0,
        'malformed_national_id' => 0,
        'unusable_gender' => 0,
        'unresolved_district' => 0,
        'unresolved_epa' => 0,
        'unresolved_section' => 0,
        'repeated_national_id' => 0,
        'repeated_serial' => 0,
    ];

    /** @var array<string, int> normalised NID => first row it appeared on */
    private array $seenNationalIds = [];

    /** @var array<string, int> "FO|serial" => first row it appeared on */
    private array $seenSerials = [];

    /** @var array<string, true> distinct FO codes, for the summary */
    private array $foCodes = [];

    /**
     * @return list<string>
     */
    public function formats(): array
    {
        return [FormatDetector::BENEFICIARY_ROSTER];
    }

    public function run(SpreadsheetReader $reader, string $format, ImportContext $context): void
    {
        $file = $context->batch->original_name;
        $sheets = FormatDetector::rosterSheets($reader);

        foreach ($sheets as $sheet) {
            $this->runSheet($reader, $sheet, $file, $context);

            if ($context->isCancelled()) {
                break;
            }
        }

        $context->perLevel['roster'] = $this->tally + [
            'sheets' => count($sheets),
            'farmer_organisations' => count($this->foCodes),
        ];
    }

    private function runSheet(SpreadsheetReader $reader, string $sheet, string $file, ImportContext $context): void
    {
        $batch = [];

        foreach ($reader->rows($sheet) as [$number, $raw]) {
            if ($context->isCancelled()) {
                break;
            }

            $row = HeaderMatcher::canonicalise($raw);
            $built = $this->buildRow($file, $sheet, $number, $row, $context);

            if ($built === null) {
                continue;
            }

            $batch[] = $built;
            $context->tick();

            if (count($batch) >= self::CHUNK) {
                $this->flush($batch, $context);
                $batch = [];
            }
        }

        $this->flush($batch, $context);
    }

    /**
     * One spreadsheet row to one database row, warning about everything odd
     * on the way past. Null means the row was spreadsheet residue.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function buildRow(string $file, string $sheet, int $number, array $row, ImportContext $context): ?array
    {
        $sourceName = CellValue::str($row['full_name'] ?? null);
        $sourceNid = CellValue::str($row['national_id'] ?? null);

        // No name and no ID is a stray format or a totals line, not a person.
        if ($sourceName === null && $sourceNid === null) {
            return null;
        }

        $name = RosterNormaliser::name($sourceName);
        $nationalId = RosterNormaliser::nationalId($sourceNid);
        $wellFormed = RosterNormaliser::nationalIdWellFormed($nationalId);
        $gender = RosterNormaliser::gender(CellValue::str($row['gender'] ?? null));

        $sourceDistrict = CellValue::str($row['district'] ?? null);
        $sourceEpa = CellValue::str($row['epa'] ?? null);
        $sourceSection = CellValue::str($row['section'] ?? null);
        $foCode = CellValue::str($row['organisation_code'] ?? null);
        $serial = CellValue::str($row['beneficiary_serial'] ?? null);

        if ($foCode !== null) {
            $this->foCodes[$foCode] = true;
        }

        $districtId = $this->resolveDistrict($sourceDistrict);
        $epaId = $districtId === null ? null : $this->resolveEpa($districtId, $sourceEpa);
        $sectionId = $epaId === null ? null : $this->resolveSection($epaId, $sourceSection);

        $this->warn($sheet, $number, $context, $serial, $row, [
            'blank_name' => [
                $name === null,
                ImportErrorType::MissingRequired,
                'No beneficiary name. The row is kept so the FO can be asked who this is.',
            ],
            'missing_national_id' => [
                $nationalId === null,
                ImportErrorType::MissingRequired,
                'No usable national ID ('.($sourceNid ?? 'blank').'). Match this one by name, or by the scanned card.',
            ],
            'malformed_national_id' => [
                $nationalId !== null && ! $wellFormed,
                ImportErrorType::InvalidNid,
                'National ID "'.$nationalId.'" is '.($nationalId === null ? 0 : strlen($nationalId)).' characters, not 8. Kept as typed — not padded.',
            ],
            'unusable_gender' => [
                $gender === null,
                ImportErrorType::InvalidGender,
                'Gender "'.(CellValue::str($row['gender'] ?? null) ?? 'blank').'" is neither M nor F. Stored as unknown.',
            ],
            'unresolved_district' => [
                $districtId === null,
                ImportErrorType::UnknownDistrict,
                'District "'.($sourceDistrict ?? 'blank').'" matches no district on file.',
            ],
            'unresolved_epa' => [
                $districtId !== null && $epaId === null,
                ImportErrorType::UnknownEpa,
                'EPA "'.($sourceEpa ?? 'blank').'" matches no EPA in '.($sourceDistrict ?? 'that district').'.',
            ],
            'unresolved_section' => [
                $epaId !== null && $sectionId === null,
                ImportErrorType::UnknownSection,
                'Section "'.($sourceSection ?? 'blank').'" matches no section in EPA '.($sourceEpa ?? '?').'. Add a spelling to RosterAliases if it is the same place.',
            ],
        ]);

        // Repeats inside the file. Reported, never resolved: which of two
        // people owns an ID is a question for the FO, not for an importer.
        if ($nationalId !== null) {
            if (isset($this->seenNationalIds[$nationalId])) {
                $this->tally['repeated_national_id']++;
                $context->warning($sheet, $number, ImportErrorType::DuplicateInFile,
                    'National ID "'.$nationalId.'" is also on row '.$this->seenNationalIds[$nationalId]
                    .'. Both rows are kept; the scanned cards will say which is which.',
                    $nationalId);
            } else {
                $this->seenNationalIds[$nationalId] = $number;
            }
        }

        if ($serial !== null && $foCode !== null) {
            $key = $foCode.'|'.$serial;

            if (isset($this->seenSerials[$key])) {
                $this->tally['repeated_serial']++;
                $context->warning($sheet, $number, ImportErrorType::DuplicateInFile,
                    'Serial "'.$serial.'" is also on row '.$this->seenSerials[$key]
                    .'. One beneficiary gets one number, so these will be renumbered at enrolment.',
                    $serial);
            } else {
                $this->seenSerials[$key] = $number;
            }
        }

        return [
            'source_file' => Str::limit($file, 180, ''),
            'source_sheet' => Str::limit($sheet, 80, ''),
            'source_row' => $number,

            'source_district' => $sourceDistrict,
            'source_add' => CellValue::str($row['add'] ?? null),
            'source_epa' => $sourceEpa,
            'source_section' => $sourceSection,
            'source_fo_code' => $foCode,
            'source_fo_name' => CellValue::str($row['organisation'] ?? null),
            'source_serial' => $serial,
            'source_name' => $sourceName,
            'source_gender' => CellValue::str($row['gender'] ?? null),
            'source_national_id' => $sourceNid,

            'search_name' => $name,
            'search_national_id' => $nationalId,
            'national_id_well_formed' => $wellFormed,
            'gender' => $gender,

            'district_id' => $districtId,
            'epa_id' => $epaId,
            'section_id' => $sectionId,
        ];
    }

    /**
     * Raise each warning whose condition is true, and tally it.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, array{0: bool, 1: ImportErrorType, 2: string}>  $checks
     */
    private function warn(string $sheet, int $number, ImportContext $context, ?string $key, array $row, array $checks): void
    {
        foreach ($checks as $name => [$failed, $type, $message]) {
            if (! $failed) {
                continue;
            }

            $this->tally[$name]++;
            $context->warning($sheet, $number, $type, $message, $key, $row);
        }
    }

    /**
     * Write a chunk.
     *
     * Upsert on the source coordinates, so re-importing a corrected file
     * updates rows instead of doubling them. Note what is NOT in the update
     * list: farmer_id, match_state, match_method, match_note, matched_at,
     * matched_by_id. A re-import must never un-match somebody already
     * enrolled in the field.
     *
     * @param  list<array<string, mixed>>  $batch
     */
    private function flush(array $batch, ImportContext $context): void
    {
        if ($batch === []) {
            return;
        }

        $now = now();

        foreach ($batch as &$row) {
            $row['id'] = (string) Str::orderedUuid();
            $row['created_at'] = $now;
            $row['updated_at'] = $now;
        }
        unset($row);

        DB::table((new RosterEntry)->getTable())->upsert(
            $batch,
            ['source_file', 'source_sheet', 'source_row'],
            [
                'source_district', 'source_add', 'source_epa', 'source_section',
                'source_fo_code', 'source_fo_name', 'source_serial',
                'source_name', 'source_gender', 'source_national_id',
                'search_name', 'search_national_id', 'national_id_well_formed', 'gender',
                'district_id', 'epa_id', 'section_id', 'updated_at',
            ]
        );

        // Upsert cannot say which rows it inserted and which it updated, and
        // the roster does not care: both mean "this line of PMU's file is now
        // in the table as sent".
        foreach ($batch as $ignored) {
            $context->count('roster', 'created');
        }
    }

    /* ─────────────────── reference-data resolution ─────────────────────── */

    /**
     * Resolution is case- and spelling-tolerant (RosterNormaliser plus the
     * checked corrections in RosterAliases) but never fuzzy: an unknown name
     * resolves to null and is warned about, rather than being attached to
     * whichever real place looked closest.
     */
    private function resolveDistrict(?string $value): ?string
    {
        $this->districts ??= District::query()->get(['id', 'name'])
            ->mapWithKeys(fn (District $d) => [RosterNormaliser::referenceKey($d->name) => $d->id])
            ->all();

        $key = RosterAliases::district(RosterNormaliser::referenceKey((string) $value));

        return $key === '' ? null : ($this->districts[$key] ?? null);
    }

    private function resolveEpa(string $districtId, ?string $value): ?string
    {
        $this->epas ??= ExtensionPlanningArea::query()->get(['id', 'district_id', 'name'])
            ->mapWithKeys(fn (ExtensionPlanningArea $e) => [
                $e->district_id.'|'.RosterNormaliser::referenceKey($e->name) => $e->id,
            ])
            ->all();

        $key = RosterAliases::epa(RosterNormaliser::referenceKey((string) $value));

        return $key === '' ? null : ($this->epas[$districtId.'|'.$key] ?? null);
    }

    private function resolveSection(string $epaId, ?string $value): ?string
    {
        $this->sections ??= Section::query()->get(['id', 'epa_id', 'name'])
            ->mapWithKeys(fn (Section $s) => [
                $s->epa_id.'|'.RosterNormaliser::referenceKey($s->name) => $s->id,
            ])
            ->all();

        $key = RosterAliases::section(RosterNormaliser::referenceKey((string) $value));

        return $key === '' ? null : ($this->sections[$epaId.'|'.$key] ?? null);
    }
}
