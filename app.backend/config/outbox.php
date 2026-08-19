<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Processor Enabled
    |--------------------------------------------------------------------------
    | Set OUTBOX_ENABLED=false to pause delivery without losing anything.
    | Messages keep queueing and go out when it is switched back on — use this
    | while a gateway is down rather than switching SMS off, which would drop
    | the notifications entirely.
    */
    'enabled' => (bool) env('OUTBOX_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Batch Size
    |--------------------------------------------------------------------------
    | Messages processed per scheduler run. The processor runs every minute, so
    | this is also the per-minute send ceiling — worth lowering if the gateway
    | rate-limits, and raising for a bulk issue run.
    */
    'batch_size' => (int) env('OUTBOX_BATCH_SIZE', 100),

    /*
    |--------------------------------------------------------------------------
    | Max Attempts
    |--------------------------------------------------------------------------
    | Attempts before a message is marked EXHAUSTED and left for an operator.
    | With the 30s-doubling backoff, eight attempts spans roughly two hours —
    | long enough to ride out a gateway outage, short enough that a genuinely
    | undeliverable number surfaces the same day.
    */
    'max_attempts' => (int) env('OUTBOX_MAX_ATTEMPTS', 8),

    /*
    |--------------------------------------------------------------------------
    | Immediate Delivery
    |--------------------------------------------------------------------------
    | Triggers pushed straight to a queue worker instead of waiting for the next
    | scheduler tick. A sign-in code that takes a minute to arrive reads as a
    | broken login; a voucher notification a minute later is fine.
    |
    | The scheduled sweep still picks these up if no worker is running, so this
    | is a latency optimisation, never the only delivery path.
    */
    'immediate_triggers' => ['LOGIN_CODE'],

    /*
    |--------------------------------------------------------------------------
    | Stuck Threshold
    |--------------------------------------------------------------------------
    | A message left in SENDING for longer than this had its worker die
    | mid-flight. The processor releases it back to the queue. Must comfortably
    | exceed the gateway HTTP timeout or it will reclaim messages still in
    | flight and send them twice.
    */
    'stuck_after_minutes' => (int) env('OUTBOX_STUCK_AFTER_MINUTES', 15),

];
