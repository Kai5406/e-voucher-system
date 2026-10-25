<?php

use App\Enums\VoucherCodeFormat;

return [

    /*
    |--------------------------------------------------------------------------
    | Voucher number format
    |--------------------------------------------------------------------------
    |
    | The STARTING position only. Once an administrator sets the format in the
    | system settings table, that choice wins and this value is ignored —
    | see App\Services\SettingsService::voucherCodeFormat().
    |
    | RANDOM     V-7K2M9QX4    unguessable, issued at allocation
    | SEQUENTIAL MZS014-0001   guessable, can be printed before enrolment
    |
    | RANDOM by default, and the default matters: if the setting is missing or
    | unreadable the system must fall back to the format that does not hand out
    | guessable numbers.
    |
    */

    'code_format' => env('VOUCHER_CODE_FORMAT', VoucherCodeFormat::RANDOM->value),

    /*
    |--------------------------------------------------------------------------
    | Sequential numbering
    |--------------------------------------------------------------------------
    |
    | How a sequential number is built: the farmer organisation's code, a
    | separator, then the sequence padded to this width.
    |
    |     MZS014 - 0001
    |
    | Four digits covers 9,999 members per FO. The largest FO in PMU's first
    | file holds 1,708, so this is roomy — but the generator refuses to run off
    | the end rather than wrapping or widening silently, because a sheet with
    | two `MZS014-0001` lines on it is worse than a sheet that was never
    | printed.
    |
    */

    'sequence_padding' => (int) env('VOUCHER_SEQUENCE_PADDING', 4),

    'sequence_separator' => env('VOUCHER_SEQUENCE_SEPARATOR', '-'),

];
