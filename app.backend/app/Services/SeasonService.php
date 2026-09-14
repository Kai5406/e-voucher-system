<?php

namespace App\Services;

use App\Models\Season;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SeasonService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Season
    {
        return DB::transaction(function () use ($data): Season {
            if (! empty($data['is_active'])) {
                Season::where('is_active', true)->update(['is_active' => false]);
            }

            $season = Season::create($data);
            Auditor::log('season.created', $season, [
                'name' => $season->name,
                'year' => $season->year,
                'is_active' => (bool) $season->is_active,
            ]);

            return $season;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Season $season, array $data): Season
    {
        return DB::transaction(function () use ($season, $data): Season {
            if (! empty($data['is_active']) && ! $season->is_active) {
                Season::where('is_active', true)->update(['is_active' => false]);
            }
            Auditor::track($season);
            $season->fill($data);
            $season->save();

            Auditor::logChange('season.updated', $season);

            return $season;
        });
    }

    /**
     * A season can only be deleted while nothing depends on it.
     *
     * The packages and vouchers tables cascade on the season key, so a delete
     * that got through would silently take every voucher issued that season
     * with it — allocations, redemptions, the audit of who received what. A
     * season with records is history, not clutter; the way to retire it is
     * `is_active = false`.
     */
    public function delete(Season $season): void
    {
        $packages = $season->packages()->count();
        $vouchers = $season->vouchers()->count();

        if ($packages > 0 || $vouchers > 0) {
            throw ValidationException::withMessages([
                'season' => sprintf(
                    'This season cannot be deleted: it has %d package%s and %d voucher%s attached. '
                    .'Mark it inactive instead.',
                    $packages,
                    $packages === 1 ? '' : 's',
                    $vouchers,
                    $vouchers === 1 ? '' : 's',
                ),
            ]);
        }

        Auditor::log('season.deleted', $season, [
            'name' => $season->name,
            'year' => $season->year,
        ]);
        $season->delete();
    }
}
