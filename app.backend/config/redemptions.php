<?php

use App\Enums\VerificationPolicy;

return [

    /*
    |--------------------------------------------------------------------------
    | Verification policy
    |--------------------------------------------------------------------------
    |
    | How much proof the counter must have that the person collecting is the
    | person entitled. The STARTING position only: once an administrator sets
    | the policy in system settings, that choice wins and this is ignored. See
    | App\Services\SettingsService::verificationPolicy().
    |
    | SECOND_FACTOR  a fingerprint match OR a checked national ID card
    | BIOMETRIC      a fingerprint match, and nothing else
    |
    | There is no value that accepts a voucher number on its own. That is the
    | whole point of this setting existing, and an unreadable value falls back
    | to SECOND_FACTOR rather than to nothing.
    |
    */

    'verification_policy' => env('REDEMPTION_VERIFICATION_POLICY', VerificationPolicy::SECOND_FACTOR->value),

    /*
    |--------------------------------------------------------------------------
    | Verification ticket lifetime
    |--------------------------------------------------------------------------
    |
    | How long a ticket issued by `POST verify/identity` can still back a
    | fingerprint claim at redemption.
    |
    | Short on purpose. The ticket is meant to cover the minute between "show
    | me who this is" and "they collected their inputs". A ticket an hour old
    | is not evidence that anybody was standing at a counter, and a long window
    | would let somebody fetch templates in the morning and spend them all
    | afternoon.
    |
    | Fifteen minutes allows for a slow queue, a dropped connection and a
    | farmer who has gone back to the car for their card, without turning the
    | ticket into a session.
    |
    */

    'verification_ticket_minutes' => (int) env('REDEMPTION_TICKET_MINUTES', 15),

];
