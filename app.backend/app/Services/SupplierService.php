<?php

namespace App\Services;

use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Agro-dealers: the companies behind the selling points. Which points sell
 * for which company is set from either side; this side sets the whole list.
 */
class SupplierService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Supplier
    {
        return DB::transaction(function () use ($data): Supplier {
            $supplier = Supplier::create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => $data['name'],
                'is_active' => $data['is_active'] ?? true,
            ]);

            if (array_key_exists('selling_point_ids', $data)) {
                $supplier->sellingPoints()->sync($data['selling_point_ids'] ?? []);
            }

            Auditor::log('supplier.created', $supplier, [
                'code' => $supplier->code,
                'name' => $supplier->name,
                'selling_point_ids' => $data['selling_point_ids'] ?? [],
            ]);

            return $supplier;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Supplier $supplier, array $data): Supplier
    {
        return DB::transaction(function () use ($supplier, $data): Supplier {
            Auditor::track($supplier);
            if (array_key_exists('code', $data)) {
                $data['code'] = strtoupper(trim((string) $data['code']));
            }
            $supplier->fill(collect($data)->only(['code', 'name', 'is_active'])->all());
            $supplier->save();
            Auditor::logChange('supplier.updated', $supplier);

            if (array_key_exists('selling_point_ids', $data)) {
                $changes = $supplier->sellingPoints()->sync($data['selling_point_ids'] ?? []);
                if ($changes['attached'] !== [] || $changes['detached'] !== []) {
                    Auditor::log('supplier.selling_points_changed', $supplier, [
                        'added' => $changes['attached'],
                        'removed' => $changes['detached'],
                    ]);
                }
            }

            return $supplier;
        });
    }

    /**
     * Refused once it has redemptions: those must keep saying who they were
     * for. Switch it off instead.
     */
    public function delete(Supplier $supplier): void
    {
        if ($supplier->redemptions()->exists()) {
            throw ValidationException::withMessages([
                'supplier' => 'This agro-dealer has redemptions and cannot be deleted. Mark it inactive instead.',
            ]);
        }

        Auditor::log('supplier.deleted', $supplier, ['code' => $supplier->code, 'name' => $supplier->name]);
        $supplier->delete();
    }
}
