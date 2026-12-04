<?php

namespace App\Services;

use App\Models\AgroDealer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AgroDealerService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $registeredBy = null): AgroDealer
    {
        $this->guardLinkedUser($data['user_id'] ?? null);

        return DB::transaction(function () use ($data, $registeredBy): AgroDealer {
            $dealer = new AgroDealer;
            $dealer->fill($data);
            $dealer->shop_code = $this->generateUniqueShopCode();
            $dealer->accreditation_status = $data['accreditation_status'] ?? 'PENDING';
            if ($registeredBy !== null) {
                $dealer->registered_by_id = $registeredBy->getKey();
            }
            $dealer->save();

            if (array_key_exists('supplier_ids', $data)) {
                $dealer->suppliers()->sync($data['supplier_ids'] ?? []);
            }

            Auditor::log(
                'dealer.created',
                $dealer,
                ['shop_name' => $dealer->shop_name, 'shop_code' => $dealer->shop_code],
                $registeredBy,
            );

            return $dealer;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(AgroDealer $dealer, array $data): AgroDealer
    {
        if (array_key_exists('user_id', $data)) {
            $this->guardLinkedUser($data['user_id']);
        }

        return DB::transaction(function () use ($dealer, $data): AgroDealer {
            Auditor::track($dealer);
            $dealer->fill($data);
            $dealer->save();

            Auditor::logChange('dealer.updated', $dealer);

            if (array_key_exists('supplier_ids', $data)) {
                $changes = $dealer->suppliers()->sync($data['supplier_ids'] ?? []);
                if ($changes['attached'] !== [] || $changes['detached'] !== []) {
                    Auditor::log('dealer.suppliers_changed', $dealer, [
                        'added' => $changes['attached'],
                        'removed' => $changes['detached'],
                    ]);
                }
            }

            return $dealer;
        });
    }

    /**
     * A shop's `Linked user` must be a DEALER-type account. Internal staff
     * who happen to have the `redemptions.create` permission (or the
     * super-role admin who implicitly holds every ability) are deliberately
     * blocked — linking a staff account to a shop muddies the audit trail
     * and the dealer-portal landing.
     */
    private function guardLinkedUser(mixed $userId): void
    {
        if ($userId === null || $userId === '') {
            return;
        }

        $user = User::query()->inCurrentOffice()->select(['id', 'user_type'])->find($userId);

        if ($user === null) {
            throw ValidationException::withMessages([
                'user_id' => 'The linked user no longer exists.',
            ]);
        }

        if ($user->user_type !== User::TYPE_DEALER) {
            throw ValidationException::withMessages([
                'user_id' => 'Only users of type "Dealer" can be linked to a shop. '.
                    'Open the user in Users and set their type to Dealer first.',
            ]);
        }
    }

    public function delete(AgroDealer $dealer): void
    {
        Auditor::log('dealer.deleted', $dealer, [
            'shop_name' => $dealer->shop_name,
            'shop_code' => $dealer->shop_code,
        ]);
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
