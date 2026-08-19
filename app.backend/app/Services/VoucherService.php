<?php

namespace App\Services;

use App\Models\Farmer;
use App\Models\Package;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Sms\VoucherNotifier;
use App\Support\VoucherFingerprint;
use Illuminate\Support\Facades\DB;

class VoucherService
{
    public function __construct(private readonly VoucherNotifier $notifier) {}

    /**
     * Issue a voucher to a farmer for a package. Caller (FormRequest) has already
     * checked the farmer is VALIDATED and that no active voucher exists for this
     * farmer + package pair.
     *
     * @param  array<string, mixed>  $data
     */
    public function allocate(array $data, ?User $allocator = null): Voucher
    {
        $voucher = DB::transaction(function () use ($data, $allocator): Voucher {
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

            // Seal the identity + entitlement snapshot only once the row exists:
            // the fingerprint binds the voucher's own ID, so it cannot be built
            // before the key is assigned. Relations are set explicitly rather
            // than lazy-loaded so the snapshot reflects the rows this
            // transaction just read, not a fresh query outside it.
            $voucher->setRelation('farmer', $farmer);
            $voucher->setRelation('package', $package->load('items'));
            $voucher->qr_payload = VoucherFingerprint::seal($voucher);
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

        // Alert the beneficiary only once the allocation is durably committed —
        // an SMS sent inside the transaction would survive a rollback and tell a
        // farmer about a voucher that does not exist.
        $this->notifier->voucherIssued($voucher);

        return $voucher;
    }

    public function cancel(Voucher $voucher): Voucher
    {
        $voucher->status = 'CANCELLED';
        $voucher->save();

        Auditor::log('voucher.cancelled', $voucher, ['voucher_code' => $voucher->voucher_code]);

        $this->notifier->voucherCancelled($voucher);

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
     * The alphabet a voucher code is drawn from: digits 2-9 and A-Z without
     * I or O.
     *
     * Every visually confusable pair is gone — no 0/O, no 1/I/l. That matters
     * more here than it looks: the code is read aloud down a phone line, copied
     * off an SMS onto a paper register, and typed at a counter by someone else.
     * A character that can be misread is a redemption that fails in front of a
     * farmer who travelled to get there.
     */
    private const CODE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /**
     * Eight characters, up from six.
     *
     * Six characters over 36 symbols is ~2 billion codes, which sounds ample
     * until you notice the lookup endpoint returns a beneficiary's name, phone
     * and village: with a national issue live, a blind guess hits a real
     * voucher often enough to be worth an attacker's time. Eight over 32 is
     * ~1.1 trillion, which puts guessing out of reach; the endpoint is
     * throttled as well, because neither control should be the only one.
     *
     * Two extra characters cost four characters in the issue SMS (the code
     * appears twice) — well inside the segment it already occupies.
     */
    private const CODE_LENGTH = 8;

    /**
     * Readable, collision-checked code. Format: `V-XXXXXXXX`.
     *
     * Codes issued before this change keep their shorter form and stay valid;
     * lookup has never cared about the length.
     */
    private function generateUniqueVoucherCode(): string
    {
        do {
            $code = 'V-'.$this->randomCodeBody();
        } while (Voucher::where('voucher_code', $code)->exists());

        return $code;
    }

    private function randomCodeBody(): string
    {
        $max = strlen(self::CODE_ALPHABET) - 1;
        $body = '';

        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            // random_int, not Str::random: this is drawn from a custom alphabet
            // and it guards money, so it must come from the CSPRNG explicitly
            // rather than from whatever a helper happens to use today.
            $body .= self::CODE_ALPHABET[random_int(0, $max)];
        }

        return $body;
    }
}
