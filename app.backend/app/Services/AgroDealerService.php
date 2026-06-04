<?php

namespace App\Services;

use App\Models\AgroDealer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AgroDealerService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $registeredBy = null): AgroDealer
    {
        return DB::transaction(function () use ($data, $registeredBy): AgroDealer {
            $dealer = new AgroDealer;
            $dealer->fill($data);
            $dealer->shop_code = $this->generateUniqueShopCode();
            $dealer->accreditation_status = $data['accreditation_status'] ?? 'PENDING';
            if ($registeredBy !== null) {
                $dealer->registered_by_id = $registeredBy->getKey();
            }
            $dealer->save();

            return $dealer;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(AgroDealer $dealer, array $data): AgroDealer
    {
        return DB::transaction(function () use ($dealer, $data): AgroDealer {
            $dealer->fill($data);
            $dealer->save();

            return $dealer;
        });
    }

    public function delete(AgroDealer $dealer): void
    {
        $dealer->delete();
    }

    /**
     * Readable, collision-checked code. Format: `AD-XXXXXX`.
     */
    private function generateUniqueShopCode(): string
    {
        do {
            $code = 'AD-'.strtoupper(Str::random(6));
        } while (AgroDealer::where('shop_code', $code)->exists());

        return $code;
    }
}
