<?php

namespace App\Support\Sms;

use App\Services\Sms\BaseSmsGateway;

/**
 * The outcome of one gateway submission attempt, in gateway-neutral terms.
 *
 * Drivers return this from their `transmit()` implementation; {@see BaseSmsGateway}
 * turns it into the sms_logs audit row. Keeping the shape here means a driver
 * never touches persistence, and adding a gateway means writing transport only.
 */
final readonly class SmsSendResult
{
    /**
     * @param  bool  $accepted  Whether the gateway accepted the message for delivery
     * @param  string|null  $messageId  Provider message ID — the DLR correlation key
     * @param  string|null  $status  Raw provider status string, kept verbatim for support
     * @param  int|null  $statusCode  Raw provider status code, when one is returned
     * @param  string|null  $cost  Raw cost string, e.g. "MWK 20.00"
     * @param  string|null  $failureReason  Why the gateway refused, when it did
     */
    private function __construct(
        public bool $accepted,
        public ?string $messageId = null,
        public ?string $status = null,
        public ?int $statusCode = null,
        public ?string $cost = null,
        public ?string $failureReason = null,
    ) {}

    public static function accepted(
        ?string $messageId,
        ?string $status = null,
        ?int $statusCode = null,
        ?string $cost = null,
    ): self {
        return new self(
            accepted: true,
            messageId: $messageId,
            status: $status,
            statusCode: $statusCode,
            cost: $cost,
        );
    }

    public static function rejected(string $failureReason, ?string $status = null, ?int $statusCode = null): self
    {
        return new self(
            accepted: false,
            status: $status,
            statusCode: $statusCode,
            failureReason: $failureReason,
        );
    }
}
