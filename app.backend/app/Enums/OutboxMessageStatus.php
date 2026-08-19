<?php

namespace App\Enums;

/**
 * Lifecycle of a message sitting in the outbox.
 *
 * Distinct from {@see SmsDeliveryStatus}: this tracks whether WE have handed
 * the message to a gateway, while that tracks what the carrier did with it
 * afterwards. A message can be SENT here and UNDELIVERED there — the beneficiary
 * still did not get it, and conflating the two hides exactly that case.
 */
enum OutboxMessageStatus: string
{
    /** Queued, not yet claimed by a worker. */
    case PENDING = 'PENDING';

    /** Claimed by a worker and in flight — guards against double delivery. */
    case SENDING = 'SENDING';

    /** Accepted by the gateway. Carrier delivery is tracked on the SMS log. */
    case SENT = 'SENT';

    /** The last attempt failed. Retried until the attempt ceiling. */
    case FAILED = 'FAILED';

    /** Attempt ceiling reached; no further automatic retries. */
    case EXHAUSTED = 'EXHAUSTED';

    /** Withdrawn by an operator before it went out. */
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::SENDING => 'Sending',
            self::SENT => 'Sent',
            self::FAILED => 'Failed',
            self::EXHAUSTED => 'Exhausted',
            self::CANCELLED => 'Cancelled',
        };
    }

    /**
     * Whether the processor should still pick this up.
     */
    public function isRetryable(): bool
    {
        return match ($this) {
            self::PENDING, self::FAILED => true,
            self::SENDING, self::SENT, self::EXHAUSTED, self::CANCELLED => false,
        };
    }

    /**
     * Whether an operator can put this back in the queue by hand.
     */
    public function isManuallyRetryable(): bool
    {
        return match ($this) {
            self::FAILED, self::EXHAUSTED, self::CANCELLED => true,
            self::PENDING, self::SENDING, self::SENT => false,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
