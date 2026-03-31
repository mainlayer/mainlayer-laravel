<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mainlayer API Key
    |--------------------------------------------------------------------------
    |
    | Your Mainlayer API key. Set this in your .env file as MAINLAYER_API_KEY.
    | You can find your API key in the Mainlayer dashboard at mainlayer.xyz.
    |
    */

    'api_key' => env('MAINLAYER_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Mainlayer API Base URL
    |--------------------------------------------------------------------------
    |
    | The base URL for the Mainlayer API. You should not need to change this
    | unless you are using a self-hosted or staging Mainlayer instance.
    |
    */

    'base_url' => env('MAINLAYER_BASE_URL', 'https://api.mainlayer.xyz'),

    /*
    |--------------------------------------------------------------------------
    | HTTP Timeout
    |--------------------------------------------------------------------------
    |
    | The number of seconds to wait for a response from the Mainlayer API
    | before timing out. Increase this if you experience timeout errors.
    |
    */

    'timeout' => env('MAINLAYER_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Cache TTL
    |--------------------------------------------------------------------------
    |
    | The number of seconds to cache entitlement checks locally. Caching
    | reduces API calls. Set to 0 to disable caching entirely.
    |
    */

    'cache_ttl' => env('MAINLAYER_CACHE_TTL', 60),

    /*
    |--------------------------------------------------------------------------
    | Entitlement Cache Driver
    |--------------------------------------------------------------------------
    |
    | Controls whether entitlements are cached in-process ('cache'), in the
    | local database ('database'), or not cached at all ('none').
    |
    | Supported: "cache", "database", "none"
    |
    */

    'cache_driver' => env('MAINLAYER_CACHE_DRIVER', 'cache'),

    /*
    |--------------------------------------------------------------------------
    | Middleware Response
    |--------------------------------------------------------------------------
    |
    | Configure how the middleware responds when a request lacks a valid
    | entitlement. 'http_status' is the status code returned and 'message'
    | is the JSON body message included in the 402 response.
    |
    */

    'middleware' => [
        'http_status' => 402,
        'message' => 'Payment Required. Please obtain an entitlement via Mainlayer.',
        'header' => 'X-Mainlayer-Entitlement',
    ],

    /*
    |--------------------------------------------------------------------------
    | Retry Configuration
    |--------------------------------------------------------------------------
    |
    | Number of times to retry a failed API request and the delay in
    | milliseconds between attempts. Set retries to 0 to disable retrying.
    |
    */

    'retries' => env('MAINLAYER_RETRIES', 2),
    'retry_delay' => env('MAINLAYER_RETRY_DELAY', 100),

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | Enable or disable logging of Mainlayer API requests and responses.
    | Uses your application's default log channel unless overridden.
    |
    */

    'logging' => [
        'enabled' => env('MAINLAYER_LOGGING', false),
        'channel' => env('MAINLAYER_LOG_CHANNEL', null),
    ],

];
