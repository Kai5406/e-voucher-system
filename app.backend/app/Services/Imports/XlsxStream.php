<?php

namespace App\Services\Imports;

use DOMElement;
use Generator;
use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Streams the cells of an .xlsx sheet straight from its XML, one row at a
 * time, in constant memory (bar the workbook's shared-strings table, which
 * Excel keeps once per file). PhpSpreadsheet re-parses the whole sheet for
 * every chunk it is asked for, which turns a million-row list into hours;
 * this reads it once.
 *
 * Values match a PhpSpreadsheet read-data-only load: strings, numbers (dates
 * stay Excel serials), booleans; an empty or styled-blank cell is null.
 * Cells are keyed by their 0-based column index.
 */
final class XlsxStream
{
    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @var array<string, string> sheet name => zip entry
     */
    private array $sheets = [];

    /**
     * @var list<string>|null
     */
    private ?array $sharedStrings = null;

    /**
     * @var array<string, bool> sheet => every formula has a cached value
     */
    private array $usable = [];

    private function __construct(private readonly string $path, private readonly ZipArchive $zip)
    {
        $this->sheets = $this->readSheets();
    }

    /**
     * Null when the file is not an Office Open XML workbook (an .xls or a
     * .csv): those keep the PhpSpreadsheet path.
     */
    public static function open(string $path): ?self
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }
        if ($zip->locateName('xl/workbook.xml') === false) {
            $zip->close();

            return null;
        }

        return new self($path, $zip);
    }

    /**
     * @return list<string>
     */
    public function sheetNames(): array
    {
        return array_keys($this->sheets);
    }

    /**
     * Highest row number the sheet declares (`<dimension ref="A1:L2006"/>`),
     * or null when the writer left it out.
     */
    public function highestRow(?string $sheet): ?int
    {
        $entry = $this->entry($sheet);
        if ($entry === null) {
            return null;
        }
        $reader = $this->xml($entry);
        try {
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'dimension') {
                    $ref = (string) $reader->getAttribute('ref');

                    return preg_match('/([0-9]+)$/', $ref, $m) === 1 ? (int) $m[1] : null;
                }
                if ($reader->localName === 'sheetData') {
                    return null;
                }
            }
        } finally {
            $reader->close();
        }

        return null;
    }

    /**
     * A sheet is streamable when every formula cell carries its cached
     * value. Excel always writes them; a workbook produced by a script may
     * not, and only a calculating reader (PhpSpreadsheet) can fill those in.
     * One pass over the XML, remembered per sheet.
     */
    public function usable(?string $sheet): bool
    {
        $entry = $this->entry($sheet);
        if ($entry === null) {
            return false;
        }
        if (isset($this->usable[$entry])) {
            return $this->usable[$entry];
        }
        $reader = $this->xml($entry);
        $ok = true;
        try {
            $more = $reader->read();
            while ($more && $ok) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                    $more = $reader->read();

                    continue;
                }
                $node = $reader->expand();
                if ($node instanceof DOMElement) {
                    foreach ($node->childNodes as $cell) {
                        if ($cell instanceof DOMElement && $cell->localName === 'c' && $this->uncachedFormula($cell)) {
                            $ok = false;
                            break;
                        }
                    }
                }
                $more = $reader->next();
            }
        } finally {
            $reader->close();
        }

        return $this->usable[$entry] = $ok;
    }

    private function uncachedFormula(DOMElement $cell): bool
    {
        $hasFormula = false;
        $hasValue = false;
        foreach ($cell->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            if ($child->localName === 'f') {
                $hasFormula = true;
            } elseif ($child->localName === 'is' || ($child->localName === 'v' && $child->textContent !== '')) {
                $hasValue = true; // a script may write `<f>…</f><v></v>`: empty, not cached
            }
        }

        return $hasFormula && ! $hasValue;
    }

    /**
     * Rows `$from`..`$to` (sheet numbering, inclusive; `$to` null = to the
     * end), each as `rowNumber => [columnIndex => value]`. Rows Excel did
     * not write (fully empty) are not yielded.
     *
     * @return Generator<int, array<int, mixed>>
     */
    public function rows(?string $sheet, int $from = 1, ?int $to = null): Generator
    {
        $entry = $this->entry($sheet);
        if ($entry === null) {
            return;
        }
        $reader = $this->xml($entry);
        try {
            $last = 0;
            $more = $reader->read();
            while ($more) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                    $more = $reader->read();

                    continue;
                }
                $attribute = $reader->getAttribute('r');
                $rowNumber = $attribute === null || $attribute === '' ? $last + 1 : (int) $attribute;
                $last = $rowNumber;
                if ($to !== null && $rowNumber > $to) {
                    return;
                }
                if ($rowNumber >= $from) {
                    $node = $reader->expand();
                    if ($node instanceof DOMElement) {
                        yield $rowNumber => $this->cells($node);
                    }
                }
                // next() skips the row's subtree and lands on the next sibling;
                // a read() here would step into that sibling's first cell.
                $more = $reader->next();
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * @return array<int, mixed>
     */
    private function cells(DOMElement $row): array
    {
        $cells = [];
        $column = -1;
        foreach ($row->childNodes as $cell) {
            if (! $cell instanceof DOMElement || $cell->localName !== 'c') {
                continue;
            }
            $ref = $cell->getAttribute('r');
            $column = $ref === '' ? $column + 1 : self::columnIndex($ref);
            $cells[$column] = $this->value($cell);
        }

        return $cells;
    }

    private function value(DOMElement $cell): mixed
    {
        $type = $cell->getAttribute('t');
        if ($type === 'inlineStr') {
            $text = '';
            foreach ($cell->getElementsByTagNameNS(self::MAIN_NS, 't') as $t) {
                $text .= $t->textContent;
            }

            return $text;
        }
        $v = null;
        foreach ($cell->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'v') {
                $v = $child->textContent;
                break;
            }
        }
        if ($v === null) {
            return null;
        }

        return match ($type) {
            's' => $this->sharedString((int) $v),
            'b' => $v === '1',
            'str', 'e' => $v,
            default => is_numeric($v) ? 0 + $v : $v,
        };
    }

    private function sharedString(int $index): string
    {
        $this->sharedStrings ??= $this->readSharedStrings();

        return $this->sharedStrings[$index] ?? '';
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(): array
    {
        if ($this->zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }
        $strings = [];
        $reader = $this->xml('xl/sharedStrings.xml');
        try {
            $more = $reader->read();
            while ($more) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'si') {
                    $more = $reader->read();

                    continue;
                }
                $node = $reader->expand();
                $text = '';
                if ($node instanceof DOMElement) {
                    foreach ($node->getElementsByTagNameNS(self::MAIN_NS, 't') as $t) {
                        $text .= $t->textContent;
                    }
                }
                $strings[] = $text;
                $more = $reader->next();
            }
        } finally {
            $reader->close();
        }

        return $strings;
    }

    /**
     * @return array<string, string>
     */
    private function readSheets(): array
    {
        $workbook = simplexml_load_string((string) $this->zip->getFromName('xl/workbook.xml'));
        $rels = simplexml_load_string((string) $this->zip->getFromName('xl/_rels/workbook.xml.rels'));
        if ($workbook === false || $rels === false) {
            throw new RuntimeException('The workbook is not readable.');
        }
        $targets = [];
        foreach ($rels->Relationship as $relationship) {
            $target = (string) $relationship['Target'];
            $targets[(string) $relationship['Id']] = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
        }
        $sheets = [];
        foreach ($workbook->sheets->sheet as $sheet) {
            $id = (string) ($sheet->attributes(self::REL_NS)['id'] ?? '');
            if (isset($targets[$id])) {
                $sheets[(string) $sheet['name']] = $targets[$id];
            }
        }

        return $sheets;
    }

    private function entry(?string $sheet): ?string
    {
        $name = $sheet ?? array_key_first($this->sheets);

        return $name === null ? null : ($this->sheets[$name] ?? null);
    }

    private function xml(string $entry): XMLReader
    {
        $reader = new XMLReader;
        if (! $reader->open('zip://'.str_replace('\\', '/', $this->path).'#'.$entry)) {
            throw new RuntimeException("Cannot read {$entry} from the workbook.");
        }

        return $reader;
    }

    /**
     * `A` → 0, `Z` → 25, `AA` → 26 (the column letters of a cell reference).
     */
    public static function columnIndex(string $reference): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($reference)) ?? '';
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }
}
