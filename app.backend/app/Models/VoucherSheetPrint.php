<?php

namespace App\Models;

use App\Enums\VoucherCodeFormat;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A sheet of voucher numbers that left the building.
 *
 * See the create migration for why this is a table and not an audit row. The
 * short version: the only useful question about a sheet found somewhere it
 * should not be is *which print is this*, and a reference on the paper is the
 * only thing that answers it.
 */
#[Fillable([
    'fo_code', 'fo_name', 'district_name',
    'lines_total', 'lines_numbered', 'lines_unnumbered',
    'first_code', 'last_code',
    'code_format', 'verification_policy',
    'reprint_number',
    'printed_by_id', 'printed_ip', 'printed_at',
    'note',
])]
class VoucherSheetPrint extends Model
{
    use BelongsToTenant, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lines_total' => 'integer',
            'lines_numbered' => 'integer',
            'lines_unnumbered' => 'integer',
            'reprint_number' => 'integer',
            'code_format' => VoucherCodeFormat::class,
            'printed_at' => 'datetime',
        ];
    }

    public function printedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by_id');
    }

    public function scopeForFo(Builder $query, string $foCode): Builder
    {
        return $query->where('fo_code', $foCode);
    }

    /**
     * The reference printed on every page.
     *
     * Short enough to read off paper and type into a search box, long enough
     * that it is not confused with a voucher number. Drawn from the id rather
     * than stored separately, so there is one source of truth.
     *
     * **The TAIL of the id, not the head.** Laravel's `HasUuids` issues
     * ordered UUIDs (v7), whose leading bits are a millisecond timestamp - so
     * the first eight hex characters of two prints made in the same minute are
     * identical. A reference that is not unique is not a reference: it points
     * at a print record nobody can find. The tail is from the random section.
     *
     * A test asserts two prints of the same FO get different references, and
     * it is the test that found this.
     */
    public function reference(): string
    {
        return 'PR-'.strtoupper(substr(str_replace('-', '', (string) $this->getKey()), -8));
    }

    /**
     * Whether this print says anything useful about a leak.
     *
     * A sheet with no numbers on it is not a list of codes, so the controls
     * that exist for the code list do not need to apply to it. Kept as a
     * method because the console shows a quieter row for these.
     */
    public function carriedCodes(): bool
    {
        return $this->lines_numbered > 0;
    }

    /**
     * "Print 3 of FO MZS014" — one line for a list.
     */
    public function label(): string
    {
        return sprintf('Print %d of FO %s', $this->reprint_number, $this->fo_code);
    }
}
