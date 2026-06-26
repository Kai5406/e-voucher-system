<?php

namespace App\Services;

use App\Models\Package;
use Illuminate\Support\Facades\DB;

class PackageService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Package
    {
        return DB::transaction(function () use ($data): Package {
            $package = Package::create([
                'season_id' => $data['season_id'],
                'name' => $data['name'],
                'type' => $data['type'],
                'is_active' => $data['is_active'] ?? true,
            ]);

            $this->syncItems($package, $data['items']);

            Auditor::log('package.created', $package, [
                'name' => $package->name,
                'type' => $package->type,
                'item_count' => count($data['items']),
            ]);

            return $package->load('items');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Package $package, array $data): Package
    {
        return DB::transaction(function () use ($package, $data): Package {
            Auditor::track($package);
            $package->fill([
                'season_id' => $data['season_id'],
                'name' => $data['name'],
                'type' => $data['type'],
                'is_active' => $data['is_active'] ?? $package->is_active,
            ])->save();

            Auditor::logChange('package.updated', $package, extraMeta: [
                'item_count' => count($data['items']),
            ]);

            $package->items()->delete();
            $this->syncItems($package, $data['items']);

            return $package->load('items');
        });
    }

    public function delete(Package $package): void
    {
        Auditor::log('package.deleted', $package, [
            'name' => $package->name,
            'type' => $package->type,
        ]);
        $package->delete();
    }

    /**
     * Replace a package's items, preserving caller-supplied order.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(Package $package, array $items): void
    {
        foreach ($items as $index => $item) {
            $package->items()->create([
                'input_name' => $item['input_name'],
                'unit' => $item['unit'] ?? 'kg',
                'quantity' => $item['quantity'],
                'order' => $item['order'] ?? $index,
            ]);
        }
    }
}
