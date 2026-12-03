<?php

use App\Services\Sms\AfricasTalkingSmsService;
use App\Services\Sms\DialoSmsService;
use App\Services\Sms\LogSmsService;
use App\Services\Sms\MeTicketSmsService;

return [

    /*
    |--------------------------------------------------------------------------
    | Active SMS Gateway
    |--------------------------------------------------------------------------
    | Which driver the App\Contracts\SmsGateway contract resolves to. Switching
    | this value swaps the gateway for the whole platform (voucher/redemption
    | notifications and the sms:test command) without touching any call site.
    |
    | Supported: 'africastalking', 'dialo', 'meticket', 'log'.
    */
    'gateway' => env('SMS_GATEWAY', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Driver Registry
    |--------------------------------------------------------------------------
    | The single source of truth mapping a gateway slug -> its driver class.
    | Used both to bind the active App\Contracts\SmsGateway and to resolve a
    | named gateway for inbound delivery-receipt webhooks. Add a gateway by
    | adding one line here.
    */
    'drivers' => [
        'africastalking' => AfricasTalkingSmsService::class,
        'dialo' => DialoSmsService::class,
        'meticket' => MeTicketSmsService::class,
        'log' => LogSmsService::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Master Switch
    |--------------------------------------------------------------------------
    | When false, domain events still queue and audit as normal but nothing is
    | handed to a gateway. Use this to stand the platform up in an environment
    | where real beneficiary phone numbers are loaded but you are not ready to
    | spend airtime on them.
    */
    'enabled' => (bool) env('SMS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Number Normalisation
    |--------------------------------------------------------------------------
    | Farmer phone numbers are captured in local form ("0888123456"). Gateways
    | require E.164. `country_code` is the dialling code prepended when a local
    | number is detected; `national_prefix` is the trunk digit stripped first,
    | and `subscriber_length` is how many digits are left afterwards. The rules
    | live in App\Rules\PhoneNumber, which is applied at capture as well as at
    | send, so a mistyped number is refused in the village rather than
    | discovered days later as an unaddressable outbox row.
    */
    'country_code' => env('SMS_COUNTRY_CODE', '265'),
    'national_prefix' => env('SMS_NATIONAL_PREFIX', '0'),
    'subscriber_length' => (int) env('SMS_SUBSCRIBER_LENGTH', 9),

    /*
    |--------------------------------------------------------------------------
    | Africa's Talking
    |--------------------------------------------------------------------------
    | Credentials live in config/africastalking.php so the shape matches the
    | rest of the estate. Only the transport knobs are here.
    */
    'africastalking' => [
        'timeout' => (int) env('AT_TIMEOUT', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | MeTicket SMS Gateway (Airtel + TNM Malawi)
    |--------------------------------------------------------------------------
    | REST gateway with an Africa's Talking-compatible response shape. The
    | gateway auto-routes each number to the correct carrier by prefix.
    |
    | 'from' must be an approved, ACTIVE sender ID on the account.
    */
    'meticket' => [
        'base_url' => env('METICKET_BASE_URL', 'https://smpp.meticketmw.com'),
        'api_key' => env('METICKET_API_KEY', ''),
        'from' => env('METICKET_FROM', ''),
        'timeout' => (int) env('METICKET_TIMEOUT', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Dialo (the Ministry's SAPP II SMS gateway)
    |--------------------------------------------------------------------------
    | JSON REST with a bearer token. 'sender' must be a sender ID approved on
    | the account; left blank, the gateway uses its default.
    */
    'dialo' => [
        'base_url' => env('DIALO_BASE_URL', 'https://sapp2-dialo.mnr.gov.mw'),
        'api_key' => env('DIALO_API_KEY', ''),
        'sender' => env('DIALO_SENDER', ''),
        'timeout' => (int) env('DIALO_TIMEOUT', 15),
    ],

];
