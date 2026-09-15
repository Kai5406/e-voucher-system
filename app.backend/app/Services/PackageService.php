<?php

namespace App\Services;

use App\Models\Package;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
                ...Package::coverageFor($data['type'], $data['covers'] ?? null),
                'is_active' => $data['is_active'] ?? true,
                'allows_partial_redemption' => (bool) ($data['allows_partial_redemption'] ?? false),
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
            $coverage = Package::coverageFor($data['type'], $data['covers'] ?? null);

            // What a package entitles a farmer to is copied onto every voucher
            // issued from it. Changing it afterwards would leave the vouchers
            // saying one thing and the package another, and the entitlement
            // rule reading from both.
            if ($package->vouchers()->exists()) {
                $issued = $package->covers();
                $wanted = array_keys(array_filter($coverage));
                if ($data['type'] !== $package->type || array_map(Package::coverageColumn(...), $issued) !== $wanted) {
                    throw ValidationException::withMessages([
                        'type' => 'This package has vouchers issued against it, so its type and what it covers '
                            .'cannot change. Create a new package instead.',
                    ]);
                }
            }

            Auditor::track($package);
            $package->fill([
                'season_id' => $data['season_id'],
                'name' => $data['name'],
                'type' => $data['type'],
                ...$coverage,
                'is_active' => $data['is_active'] ?? $package->is_active,
                'allows_partial_redemption' => array_key_exists('allows_partial_redemption', $data)
                    ? (bool) $data['allows_partial_redemption']
                    : $package->allows_partial_redemption,
            ])->save();

            Auditor::logChange('package.updated', $package, extraMeta: [
                'item_count' => count($data['items']),
            ]);

            // Items are rewritten wholesale, which gives every row a new id.
            // That is fine until a voucher has been issued against the
            // package: from then on the items are what farmers were promised,
            // and what redemptions record having handed over. So once vouchers
            // exist the items are frozen — the name, the type, the active flag
            // and the partial setting still change; the contents do not.
            if ($package->vouchers()->exists()) {
                if ($this->itemsDiffer($package, $data['items'])) {
                    throw ValidationException::withMessages([
                        'items' => 'This package has vouchers issued against it, so its inputs cannot change. '
                            .'Create a new package for a different set of inputs.',
                    ]);
                }

                return $package->load('items');
            }

            $package->items()->delete();
            $this->syncItems($package, $data['items']);

            return $package->load('items');
        });
    }

    /**
     * Would these items change what the package contains? Compares the things
     * a farmer would notice — name, unit, quantity, order — and ignores ids.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function itemsDiffer(Package $package, array $items): bool
    {
        $normalise = static fn (array $rows): array => array_values(array_map(
            static fn (array $r): string => sprintf(
                '%s|%s|%.2f',
                trim((string) $r['input_name']),
                trim((string) ($r['unit'] ?? 'kg')),
                (float) $r['quantity'],
            ),
            $rows,
        ));

        $current = $package->items()->orderBy('order')->get(['input_name', 'unit', 'quantity'])->toArray();

        $incoming = $items;
        usort($incoming, static fn (array $a, array $b): int => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));

        return $normalise($current) !== $normalise($incoming);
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
