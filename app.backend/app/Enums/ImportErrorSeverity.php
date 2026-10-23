<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum ImportErrorSeverity: string
{
    use EnumHelpers;

    case Error = 'error';
    case Warning = 'warning';

    public function label(): string
    {
        return match ($this) {
            self::Error => 'Error',
            self::Warning => 'Warning',
        };
    }
}
