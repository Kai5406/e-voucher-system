<?php

namespace App\Services\Sms\Concerns;

/**
 * Shared cost-string parsing for gateways whose responses report cost as a
 * currency-prefixed string, e.g. "MWK 20.00". Both the Africa's Talking and
 * MeTicket gateways use this format.
 */
trait ParsesSmsCost
{
    /**
     * Parse a gateway cost string, e.g. "MWK 20.00" into ['MWK', '20.00'].
     *
     * @return array{string|null, string|null} [currency, value]
     */
    protected function parseCost(?string $cost): array
    {
        if (blank($cost)) {
            return [null, null];
        }

        $parts = preg_split('/\s+/', trim((string) $cost), 2);

        if ($parts === false || count($parts) !== 2) {
            return [null, null];
        }

        [$currency, $value] = $parts;

        if (! is_numeric($value)) {
            return [$currency, null];
        }

        return [$currency, $value];
    }
}
