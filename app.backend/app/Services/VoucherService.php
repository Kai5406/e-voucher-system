<?php

namespace App\Services;

use App\Models\Farmer;
use App\Models\Package;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VoucherService
{
    /**
     * Issue a voucher to a farmer for a package. Caller (FormRequest) has already
     * checked the farmer is VALIDATED and that no active voucher exists for this
     * farmer + package pair.
     *
     * @param  array<string, mixed>  $data
     */
    public function allocate(array $data, ?User $allocator = null): Voucher
    {
        return DB::transaction(function () use ($data, $allocator): Voucher {
            /** @var Farmer $farmer */
            $farmer = Farmer::query()->findOrFail($data['farmer_id']);
            /** @var Package $package */
            $package = Package::query()->findOrFail($data['package_id']);

            $voucher = new Voucher;
            $voucher->voucher_code = $this->generateUniqueVoucherCode();
            $voucher->season_id = $package->season_id;
            $voucher->package_id = $package->id;
            $voucher->package_type = $package->type;
            $voucher->farmer_id = $farmer->id;
            $voucher->group_id = $farmer->group_id;
            $voucher->status = 'ISSUED';
            $voucher->issued_at = now();
            if ($allocator !== null) {
                $voucher->allocated_by_id = $allocator->getKey();
            }
            $voucher->save();

            Auditor::log(
                'voucher.allocated',
                $voucher,
                [
                    'farmer_id' => $farmer->id,
                    'farmer_name' => $farmer->full_name,
                    'package_id' => $package->id,
                    'package_name' => $package->name,
                    'package_type' => $package->type,
                ],
                $allocator,
            );

            return $voucher;
        });
    }

    public function cancel(Voucher $voucher): Voucher
    {
        $voucher->status = 'CANCELLED';
        $voucher->save();

        Auditor::log('voucher.cancelled', $voucher, ['voucher_code' => $voucher->voucher_code]);

        return $voucher;
    }

    public function delete(Voucher $voucher): void
    {
        Auditor::log('voucher.deleted', $voucher, [
            'voucher_code' => $voucher->voucher_code,
            'status_at_deletion' => $voucher->status,
        ]);
        $voucher->delete();
    }

    /**
     * Readable, collision-checked code. Format: `V-XXXXXX`.
     */
    private function generateUniqueVoucherCode(): string
    {
        do {
            $code = 'V-'.strtoupper(Str::random(6));
        } while (Voucher::where('voucher_code', $code)->exists());

        return $code;
    }
}
