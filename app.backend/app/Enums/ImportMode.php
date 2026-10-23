<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

enum ImportMode: string
{
    use EnumHelpers;

    case DryRun = 'dry_run';
    case Commit = 'commit';

    public function label(): string
    {
        return match ($this) {
            self::DryRun => 'Dry run (validate only)',
            self::Commit => 'Commit',
        };
    }
}
