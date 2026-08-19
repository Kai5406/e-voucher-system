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

    /**
     * There was no usable address to send to — a blank, a typo, a landline.
     *
     * Recorded rather than skipped. The alternative is what this system used to
     * do: log a warning and move on, leaving a beneficiary who was issued a
     * voucher and never told about it, with nothing on screen to say so. Since
     * the SMS *is* the voucher, a silent skip is the most expensive failure the
     * platform has, and it has to be a row an operator can count.
     */
    case UNREACHABLE = 'UNREACHABLE';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::SENDING => 'Sending',
            self::SENT => 'Sent',
            self::FAILED => 'Failed',
            self::EXHAUSTED => 'Exhausted',
            self::CANCELLED => 'Cancelled',
            self::UNREACHABLE => 'Unreachable',
        };
    }

    /**
     * Whether the processor should still pick this up.
     */
    public function isRetryable(): bool
    {
        return match ($this) {
            self::PENDING, self::FAILED => true,
            self::SENDING, self::SENT, self::EXHAUSTED, self::CANCELLED, self::UNREACHABLE => false,
        };
    }

    /**
     * Whether an operator can put this back in the queue by hand.
     *
     * UNREACHABLE is excluded deliberately. A retry would send to the same
     * unusable address and fail identically; the fix lives on the beneficiary's
     * record, not in the outbox.
     */
    public function isManuallyRetryable(): bool
    {
        return match ($this) {
            self::FAILED, self::EXHAUSTED, self::CANCELLED => true,
            self::PENDING, self::SENDING, self::SENT, self::UNREACHABLE => false,
        };
    }

    /**
     * States that will never resolve on their own.
     *
     * This is the "needs a human" set the notifications dashboard counts and
     * the `?problems=1` filter selects.
     */
    public function needsAttention(): bool
    {
        return match ($this) {
            self::FAILED, self::EXHAUSTED, self::UNREACHABLE => true,
            self::PENDING, self::SENDING, self::SENT, self::CANCELLED => false,
        };
    }

    /**
     * @return list<string>
     */
    public static function needingAttention(): array
    {
        return array_values(array_map(
            static fn (self $case): string => $case->value,
            array_filter(self::cases(), static fn (self $case): bool => $case->needsAttention()),
        ));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
