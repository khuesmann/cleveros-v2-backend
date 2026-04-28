<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    // Dev: localhost:3000 (Nuxt). Production: set FRONTEND_URL in .env.
    'allowed_origins' => array_filter([
        'http://localhost:3000',
        env('FRONTEND_URL'),
    ]),

    // Dev: *.test subdomains (Valet/dnsmasq). Production: set FRONTEND_URL_PATTERN in .env.
    'allowed_origins_patterns' => [
        '#^https?://[a-z0-9-]+\.test(:\d+)?$#',
        env('FRONTEND_URL_PATTERN', ''),
    ],

    'allowed_headers' => ['Content-Type', 'Authorization', 'Accept', 'X-Requested-With'],

    'exposed_headers' => [],

    'max_age' => 86400,

    'supports_credentials' => false,

];
