<?php

declare(strict_types=1);

return [
    // 'production' (https://api.tbcbank.ge) or 'test' (https://test-api.tbcbank.ge).
    // Test and production use different credentials.
    'environment' => env('TBC_ENVIRONMENT', 'production'),

    // Leave empty to use the host of the selected environment.
    'base_url' => env('TBC_BASE_URL'),
    'token_url' => env('TBC_TOKEN_URL'),

    // Client ID and Secret of the API integration (Business Internet Banking for
    // production, a developer portal App for the test environment).
    'client_id' => env('TBC_CLIENT_ID'),
    'client_secret' => env('TBC_CLIENT_SECRET'),

    // Each part of the API gets its own token with its own scope.
    'scopes' => [
        'accounts' => env('TBC_ACCOUNTS_SCOPE', 'bab_accounts'),
        'transfers' => env('TBC_TRANSFERS_SCOPE', 'bab_transfers'),
    ],

    'http' => [
        // Whole seconds, at least 1.
        'timeout' => env('TBC_HTTP_TIMEOUT', 30),
        'connect_timeout' => env('TBC_HTTP_CONNECT_TIMEOUT', 10),
        // Attempts for a GET when the connection fails or TBC answers 502, 503 or 504.
        // A transfer POST is sent once; only a 401 sends it again, with a new token,
        // because TBC refuses the token before it processes the request.
        'retry_times' => env('TBC_HTTP_RETRY_TIMES', 2),
        'retry_sleep_ms' => env('TBC_HTTP_RETRY_SLEEP_MS', 250),
    ],

    'token_cache' => [
        // A store from config/cache.php; empty uses the default store.
        'store' => env('TBC_TOKEN_CACHE_STORE'),
        'key_prefix' => env('TBC_TOKEN_CACHE_PREFIX', 'tbc-sdk:token:'),
        'safety_ttl' => env('TBC_TOKEN_CACHE_SAFETY_TTL', 60),
    ],
];
