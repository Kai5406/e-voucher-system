<?php

namespace App\Enums;

use App\Contracts\SmsGateway;

/**
 * Normalized, gateway-agnostic SMS delivery lifecycle.
 *
 * Every {@see SmsGateway} driver maps its own provider vocabulary (Africa's
 * Talking's "Success/Failed", MeTicket's "DELIVRD/UNDELIV", …) into these
 * cases, so the rest of the platform reasons about delivery uniformly.
 */
enum SmsDeliveryStatus: string
{
    /** Queued by us, not yet handed to a gateway. */
    case PENDING = 'PENDING';

    /** Accepted by the gateway / submitted to the carrier — no handset confirmation yet. */
    case SENT = 'SENT';

    /** Carrier confirmed delivery to the handset. */
    case DELIVERED = 'DELIVERED';

    /** Carrier could not deliver (handset off, invalid number); usually refunded. */
    case UNDELIVERED = 'UNDELIVERED';

    /** Gateway or carrier error (insufficient balance, network failure). */
    case FAILED = 'FAILED';

    /** Rejected before delivery (unapproved sender ID, blacklisted recipient). */
    case REJECTED = 'REJECTED';

    /** Validity window elapsed before the carrier could deliver. */
    case EXPIRED = 'EXPIRED';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::SENT => 'Sent',
            self::DELIVERED => 'Delivered',
            self::UNDELIVERED => 'Undelivered',
            self::FAILED => 'Failed',
            self::REJECTED => 'Rejected',
            self::EXPIRED => 'Expired',
        };
    }

    /**
     * Whether the carrier confirmed handset delivery.
     */
    public function isDelivered(): bool
    {
        return $this === self::DELIVERED;
    }

    /**
     * Whether this status is final — no further delivery callbacks are expected.
     */
    public function isTerminal(): bool
    {
        return match ($this) {
            self::DELIVERED, self::UNDELIVERED, self::FAILED, self::REJECTED, self::EXPIRED => true,
            self::PENDING, self::SENT => false,
        };
    }

    /**
     * Whether this status represents a delivery failure (as opposed to success
     * or still in flight).
     */
    public function isFailure(): bool
    {
        return match ($this) {
            self::UNDELIVERED, self::FAILED, self::REJECTED, self::EXPIRED => true,
            self::PENDING, self::SENT, self::DELIVERED => false,
        };
    }

    /**
     * Every case value — for `Rule::in()` on the SMS log filter endpoint.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
