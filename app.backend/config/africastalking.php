<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sandbox Mode
    |--------------------------------------------------------------------------
    | Sandbox messages are never delivered to real handsets and cost nothing.
    | The endpoint is selected from the username: "sandbox" hits the sandbox
    | API, anything else hits live — this flag exists so the UI and the logs
    | can say which mode a message went out in without re-deriving it.
    */
    'sandbox' => (bool) env('AT_SANDBOX', true),

    /*
    |--------------------------------------------------------------------------
    | Credentials
    |--------------------------------------------------------------------------
    | Sandbox username is always literally "sandbox".
    | Production username is the Africa's Talking account username.
    */
    'username' => env('AT_USERNAME', 'sandbox'),
    'api_key' => env('AT_API_KEY', ''),

    // Live credentials — only used when --live is passed to sms:test.
    'live_username' => env('AT_LIVE_USERNAME', ''),
    'live_api_key' => env('AT_LIVE_API_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Sender ID
    |--------------------------------------------------------------------------
    | Alphanumeric sender ID or shortcode registered with Africa's Talking.
    | Leave blank to use the default shared shortcode. A sender ID that is not
    | approved on the account is rejected at submission, not at delivery.
    */
    'from' => env('AT_FROM', ''),

    /*
    |--------------------------------------------------------------------------
    | API Endpoints
    |--------------------------------------------------------------------------
    | Chosen by username, per the note above.
    */
    'endpoints' => [
        'sandbox' => 'https://api.sandbox.africastalking.com/version1/messaging',
        'live' => 'https://api.africastalking.com/version1/messaging',
    ],

];
