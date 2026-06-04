<?php

namespace App\Services;

use App\Models\AgroDealer;
use App\Models\Redemption;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RedemptionService
{
    /**
     * Redeem a voucher at an agro-dealer. Transactional: the redemption row
     * is created and the voucher flips to REDEEMED with `redeemed_at` set.
     *
     * @param  array<string, mixed>  $data  voucher_id, agro_dealer_id?, channel?, notes?, gps_lat/lng?
     */
    public function redeem(array $data, ?User $redeemedBy = null): Redemption
    {
        $dealer = $this->resolveDealer($data, $redeemedBy);

        return DB::transaction(function () use ($data, $dealer, $redeemedBy): Redemption {
            /** @var Voucher $voucher */
            $voucher = Voucher::query()->lockForUpdate()->findOrFail($data['voucher_id']);

            if ($voucher->status !== 'ISSUED') {
                throw ValidationException::withMessages([
                    'voucher_id' => 'Only ISSUED vouchers can be redeemed (current status: '.$voucher->status.').',
                ]);
            }

            $now = now();

            $redemption = Redemption::create([
                'voucher_id' => $voucher->id,
                'agro_dealer_id' => $dealer->id,
                'redeemed_by_user_id' => $redeemedBy?->getKey(),
                'channel' => $data['channel'] ?? 'WEB',
                'gps_lat' => $data['gps_lat'] ?? null,
                'gps_lng' => $data['gps_lng'] ?? null,
                'notes' => $data['notes'] ?? null,
                'redeemed_at' => $now,
            ]);

            $voucher->status = 'REDEEMED';
            $voucher->redeemed_at = $now;
            $voucher->save();

            return $redemption;
        });
    }

    /**
     * Resolve the dealer: explicit `agro_dealer_id` wins; otherwise infer from
     * the authenticated user's linked dealer profile. Required either way.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveDealer(array $data, ?User $user): AgroDealer
    {
        if (! empty($data['agro_dealer_id'])) {
            /** @var AgroDealer $dealer */
            $dealer = AgroDealer::query()->findOrFail($data['agro_dealer_id']);

            return $dealer;
        }

        if ($user !== null) {
            $dealer = AgroDealer::query()->where('user_id', $user->getKey())->first();
            if ($dealer !== null) {
                return $dealer;
            }
        }

        throw ValidationException::withMessages([
            'agro_dealer_id' => 'No agro-dealer is linked to this user; provide agro_dealer_id explicitly.',
        ]);
    }
}
