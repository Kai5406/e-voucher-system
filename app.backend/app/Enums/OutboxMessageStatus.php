<?php

namespace App\Enums;

use App\Support\Sms\SmsTriggerCatalog;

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

    /**
     * Too old to be worth sending.
     *
     * The state that makes switching on a real gateway safe. The outbox is
     * durable by design: a message queues inside the transaction of the event
     * that caused it, and waits. With `SMS_GATEWAY=log` it waits for ever, and
     * a dev or staging environment accumulates months of them.
     *
     * The day somebody sets a live gateway, the scheduler's next run would
     * deliver that whole backlog at once - "your voucher is ready" about a
     * voucher issued in August, to a beneficiary who collected it in
     * September, or a sign-in code from a login two months ago. Real airtime,
     * real alarm, and a support call nobody can explain.
     *
     * So age is a reason not to send, and it is a recorded reason rather than
     * a silent skip: each trigger declares how long its message stays worth
     * sending (see {@see SmsTriggerCatalog}), and anything
     * past that is swept to this state with its age in `error`.
     */
    case STALE = 'STALE';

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
            self::STALE => 'Expired before sending',
        };
    }

    /**
     * Whether the processor should still pick this up.
     */
    public function isRetryable(): bool
    {
        return match ($this) {
            self::PENDING, self::FAILED => true,
            self::SENDING, self::SENT, self::EXHAUSTED, self::CANCELLED,
            self::UNREACHABLE, self::STALE => false,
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
            // STALE is excluded on purpose. A hand retry would re-send a
            // message whose moment has passed, which is the thing the sweep
            // exists to stop - and `retry()` resets the attempt counter, so
            // the row would simply be swept again on the next run. If the
            // message genuinely still matters, the event should be fired
            // again, not the old row revived.
            self::PENDING, self::SENDING, self::SENT, self::UNREACHABLE, self::STALE => false,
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
            // STALE is a decision the system made correctly, not a problem
            // waiting for a human. It is counted separately, because a pile of
            // them says the gateway has been off for a while - which is worth
            // knowing, but is not the same as a delivery that broke.
            self::PENDING, self::SENDING, self::SENT, self::CANCELLED, self::STALE => false,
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
