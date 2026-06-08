<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only reference data — the 28 Malawi districts. Seeded once from
 * `database/data/districts.csv`. Provides the canonical district `code`
 * (e.g. `LL`) and Ministry of Finance `vote_code` (e.g. `911`) that show
 * up on every farmer and group record.
 */
#[Fillable(['code', 'vote_code', 'name', 'sort_order'])]
class District extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }
}
