<?php

namespace App\Services;

use App\Models\Season;
use Illuminate\Support\Facades\DB;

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

    public function delete(Season $season): void
    {
        Auditor::log('season.deleted', $season, [
            'name' => $season->name,
            'year' => $season->year,
        ]);
        $season->delete();
    }
}
