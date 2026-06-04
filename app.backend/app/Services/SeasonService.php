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

            return Season::create($data);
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
            $season->fill($data);
            $season->save();

            return $season;
        });
    }

    public function delete(Season $season): void
    {
        $season->delete();
    }
}
