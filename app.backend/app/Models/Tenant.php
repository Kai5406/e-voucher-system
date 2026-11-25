<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One office (tenant): a donor programme run through SAPP II, such as IFAD or
 * ILSA. Each office has its own farmers, vouchers and trail, in the same
 * database, separated by `tenant_id`.
 */
#[Fillable(['code', 'name', 'brand', 'is_active'])]
class Tenant extends Model
{
    use HasUuids;

    /**
     * The office every row that existed before offices did belongs to. Fixed,
     * so the migration that labels those rows and the tests agree on it.
     */
    public const FOUNDING_ID = '01936b2e-0000-7000-8000-000000000001';

    /**
     * The demo office (Database\Seeders\DemoOfficeSeeder). Its people are
     * made up.
     */
    public const DEMO_CODE = 'demo';

    protected function casts(): array
    {
        return [
            'brand' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_user')->withTimestamps();
    }
}
