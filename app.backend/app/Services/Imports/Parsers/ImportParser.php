<?php

namespace App\Services\Imports\Parsers;

use App\Services\Imports\ImportContext;
use App\Services\Imports\SpreadsheetReader;

/**
 * One parser per import type. Runs inside the batch transaction; records
 * row outcomes on the context; never throws for a bad row.
 */
interface ImportParser
{
    /**
     * Formats (FormatDetector constants) this parser accepts.
     *
     * @return list<string>
     */
    public function formats(): array;

    public function run(SpreadsheetReader $reader, string $format, ImportContext $context): void;
}
