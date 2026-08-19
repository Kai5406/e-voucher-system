<?php

namespace App\Services;

use App\Models\AgroDealer;
use App\Models\AuditEvent;
use App\Models\Redemption;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Sms\VoucherNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RedemptionService
{
    public const UNLINKED_DEALER_MESSAGE =
        'Your account is not linked to an agro-dealer shop. Ask an administrator to link your account in '.
        'Agro-dealers → your shop → Linked user.';

    public function __construct(private readonly VoucherNotifier $notifier) {}

    /**
     * Redeem a voucher at an agro-dealer. Transactional: the redemption row
     * is created and the voucher flips to REDEEMED with `redeemed_at` set.
     *
     * @param  array<string, mixed>  $data  voucher_id, agro_dealer_id?, channel?, notes?, gps_lat/lng?
     */
    public function redeem(array $data, ?User $redeemedBy = null): Redemption
    {
        $dealer = $this->resolveDealer($data, $redeemedBy);

        $redemption = DB::transaction(function () use ($data, $dealer, $redeemedBy): Redemption {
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

        // Fired after commit, and outside the lock: this alert is the
        // beneficiary's only chance to notice a redemption they did not
        // authorise, so it must reflect a redemption that actually happened —
        // and it must not hold the row lock open while a carrier is slow.
        $this->notifier->voucherRedeemed($redemption);

        return $redemption;
    }

    /**
     * Resolve the dealer: explicit `agro_dealer_id` wins; otherwise infer from
     * the authenticated user's linked dealer profile. Required either way.
     *
     * When neither is available we audit a `redemption.failed` event so an
     * investigator can spot users who keep attempting to redeem from an
     * unlinked account — usually a setup oversight by the admin who created
     * the user but forgot to link them in the Agro-dealers form.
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

        Auditor::log(
            action: 'redemption.failed',
            subject: null,
            meta: [
                'reason' => 'unlinked_dealer',
                'error' => self::UNLINKED_DEALER_MESSAGE,
                'voucher_id' => $data['voucher_id'] ?? null,
            ],
            actor: $user,
            outcome: AuditEvent::OUTCOME_FAILURE,
        );

        throw ValidationException::withMessages([
            'agro_dealer_id' => self::UNLINKED_DEALER_MESSAGE,
        ]);
    }
}
