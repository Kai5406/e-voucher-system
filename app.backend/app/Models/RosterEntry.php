<?php

namespace App\Models;

use App\Enums\RosterMatchMethod;
use App\Enums\RosterMatchState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of PMU's official beneficiary list.
 *
 * This is evidence, not a person. The `source_*` columns are what PMU sent
 * and are never written again after the import; the farmer record created in
 * the field is the person, and `farmer_id` is the claim that ties the two
 * together.
 *
 * See the create migration for why the table exists and what state it can be
 * in. The short version: a row here grants nothing. Only a bound, validated
 * farmer can hold a voucher.
 */
#[Fillable([
    'source_file', 'source_sheet', 'source_row',
    'source_district', 'source_add', 'source_epa', 'source_section',
    'source_fo_code', 'source_fo_name', 'source_serial',
    'source_name', 'source_gender', 'source_national_id',
    'search_name', 'search_national_id', 'national_id_well_formed', 'gender',
    'district_id', 'epa_id', 'section_id',
])]
class RosterEntry extends Model
{
    use HasUuids;

    protected $table = 'beneficiary_roster';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_row' => 'integer',
            'national_id_well_formed' => 'boolean',
            'match_state' => RosterMatchState::class,
            'match_method' => RosterMatchMethod::class,
            'matched_at' => 'datetime',
        ];
    }

    /* ─────────────────────────── relations ─────────────────────────────── */

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function extensionPlanningArea(): BelongsTo
    {
        return $this->belongsTo(ExtensionPlanningArea::class, 'epa_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function matchedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by_id');
    }

    /* ─────────────────────────── scopes ───────────────────────────────── */

    /** Rows still looking for a person. What the field app searches. */
    public function scopeUnmatched(Builder $query): Builder
    {
        return $query->where('match_state', RosterMatchState::UNMATCHED);
    }

    public function scopeForFo(Builder $query, string $foCode): Builder
    {
        return $query->where('source_fo_code', $foCode);
    }

    /* ─────────────────────────── helpers ──────────────────────────────── */

    /**
     * Whether the reference data in the file resolved to real rows. A row
     * that did not resolve is still importable and still matchable — it just
     * cannot be filtered by district or EPA on a report.
     */
    public function isPlaced(): bool
    {
        return $this->district_id !== null && $this->epa_id !== null && $this->section_id !== null;
    }

    /**
     * "MZS014-0001 · Lemson Ziwa" — how a roster row is shown to an
     * enumerator choosing between candidates.
     */
    public function label(): string
    {
        return trim(($this->source_serial ?? '').' · '.($this->source_name ?? 'Unnamed'));
    }
}
