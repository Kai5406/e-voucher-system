<?php

namespace App\Support;

use App\Models\Voucher;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * A sealed snapshot of who a voucher was issued to and what it entitles them
 * to, taken at the moment of issue and stored on `vouchers.qr_payload`.
 *
 * The voucher code alone says nothing about its holder: a code read off someone
 * else's SMS looks identical to the real thing at the till. The fingerprint
 * binds the code to a named person, their national ID, the package, and the
 * issue timestamp, so a dealer can confirm the person in front of them is the
 * person the voucher was issued to — and can do it against a value that cannot
 * be edited, because Laravel's encrypter authenticates the ciphertext with a
 * MAC. Tampering does not produce a different beneficiary; it produces a
 * decryption failure.
 *
 * It is a *snapshot*, deliberately. If a farmer's record is later corrected,
 * the fingerprint still shows what was true when the entitlement was granted,
 * which is what an auditor reconstructing a season needs.
 *
 * Encrypted rather than merely signed so the payload can be printed or
 * transported through a channel we do not control without exposing a national
 * ID to anyone who happens to see it.
 */
final class VoucherFingerprint
{
    /**
     * Payload schema version. Stamped into every fingerprint so a reader years
     * from now can tell which shape it is holding, and so the format can change
     * without old vouchers becoming unreadable.
     */
    public const VERSION = 1;

    /**
     * Build the sealed payload for a freshly issued voucher.
     *
     * Expects `farmer` and `package.items` to be loadable — the caller has just
     * created the voucher inside a transaction, so they are.
     */
    public static function seal(Voucher $voucher): string
    {
        return Crypt::encryptString(json_encode(self::claims($voucher), JSON_THROW_ON_ERROR));
    }

    /**
     * Open a sealed payload.
     *
     * Returns null when the value is absent, was not produced by this
     * application, or has been altered — all three are the same answer to the
     * only question a caller has: can I trust what this says?
     *
     * @return array<string, mixed>|null
     */
    public static function open(?string $payload): ?array
    {
        if (blank($payload)) {
            return null;
        }

        try {
            $claims = json_decode(Crypt::decryptString($payload), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        return is_array($claims) ? $claims : null;
    }

    /**
     * Whether a sealed payload still describes the voucher it is attached to.
     *
     * Catches a fingerprint copied from one voucher row onto another — the
     * ciphertext verifies fine on its own, because it is genuine; it just
     * belongs to a different voucher.
     */
    public static function matches(Voucher $voucher, ?string $payload = null): bool
    {
        $claims = self::open($payload ?? $voucher->qr_payload);

        return $claims !== null
            && ($claims['code'] ?? null) === $voucher->voucher_code
            && ($claims['vid'] ?? null) === $voucher->getKey();
    }

    /**
     * The claim set. Kept flat and short-keyed: this gets encrypted, base64'd,
     * and may one day have to survive being rendered as a barcode.
     *
     * @return array<string, mixed>
     */
    private static function claims(Voucher $voucher): array
    {
        $farmer = $voucher->farmer;
        $package = $voucher->package;

        return [
            'v' => self::VERSION,
            'vid' => $voucher->getKey(),
            'code' => $voucher->voucher_code,
            'issued_at' => $voucher->issued_at?->toIso8601String(),
            'season' => $voucher->season?->name,
            'beneficiary' => [
                'id' => $farmer?->getKey(),
                'name' => $farmer?->full_name,
                'nid' => $farmer?->national_id,
                'code' => $farmer?->farmer_code,
            ],
            'package' => [
                'id' => $package?->getKey(),
                'name' => $package?->name,
                'type' => $voucher->package_type,
                'items' => $package?->items->map(fn ($item): array => [
                    'name' => $item->input_name,
                    'qty' => $item->quantity,
                    'unit' => $item->unit,
                ])->values()->all() ?? [],
            ],
        ];
    }
}
