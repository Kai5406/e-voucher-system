<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
|
| Published rather than left on the framework default, which allows every
| origin. Authentication here is a bearer token in a header, not a cookie, so
| a permissive policy is not the session-riding hole it would be for a
| cookie-session app — but it still lets any page on the internet script the
| API with a token it has obtained, and there is no reason to offer that.
|
| Set CORS_ALLOWED_ORIGINS to the console's address (comma-separated for more
| than one). Behind the single-origin Docker deployment the SPA and the API
| share a host and no preflight happens at all; this matters for a split
| deployment and for local development against Herd.
|
*/

$origins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', (string) env('FRONTEND_URL', ''))),
)));

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // Falling back to '*' keeps a fresh checkout working; production sets the
    // variable. An empty list would silently break every browser client.
    'allowed_origins' => $origins !== [] ? $origins : ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // The SPA reads the filename off CSV and PDF downloads.
    'exposed_headers' => ['Content-Disposition'],

    'max_age' => 3600,

    // Bearer tokens, not cookies. Credentialed requests are never needed, and
    // enabling them is incompatible with the '*' fallback above.
    'supports_credentials' => false,

];
