<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Scanner
    |--------------------------------------------------------------------------
    | What the field is enrolling on. Recorded against every capture so that a
    | faulty unit can be traced to the enrolments it produced.
    */
    'device_model' => env('BIOMETRIC_DEVICE_MODEL', 'SecuGen Hamster Plus HSDU03P'),

    /*
    |--------------------------------------------------------------------------
    | Fingers
    |--------------------------------------------------------------------------
    | How many distinct fingers an enrolment needs before the beneficiary is
    | considered biometrically enrolled. Three, raised from two at PMU's
    | request in October 2026: two thumbs left nobody a spare, and a hand
    | injured between enrolment and redemption locked people out of their own
    | voucher. A third finger is the cheapest insurance against that.
    |
    | It is a minimum, not a cap: an officer may capture more, and more is
    | better. Nothing refuses an enrolment for having too few — the count only
    | decides who appears on the follow-up list.
    */
    'required_fingers' => (int) env('BIOMETRIC_REQUIRED_FINGERS', 3),

    /*
    |--------------------------------------------------------------------------
    | Quality
    |--------------------------------------------------------------------------
    | The SDK reports 0–100. Captures below `good_quality` are accepted and
    | flagged for a re-take rather than refused: fingertips worn flat by hoe
    | handles are ordinary here, and a threshold that refuses them turns a
    | farming life into an exclusion from the programme.
    */
    'good_quality' => (int) env('BIOMETRIC_GOOD_QUALITY', 60),

    /*
    |--------------------------------------------------------------------------
    | Template size guard
    |--------------------------------------------------------------------------
    | A minutiae record is a few hundred bytes. A megabyte of base64 is not a
    | template — it is an image, or a bug, and either way it must not be
    | written to the beneficiary table.
    */
    'max_template_bytes' => (int) env('BIOMETRIC_MAX_TEMPLATE_BYTES', 8192),

];
