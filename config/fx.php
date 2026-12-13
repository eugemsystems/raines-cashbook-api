<?php

return [
    // The currency provider rates are quoted against; other pairs are crossed through it.
    'base' => env('FX_BASE', 'USD'),

    // A provider rate older than this is not used for new entries (admin overrides never expire).
    'max_age_days' => 7,

    // Health check: warn when the newest provider rate is older than this.
    'stale_after_days' => 3,

    // Generic JSON provider (see HttpFxRateProvider). Leave the URL empty to disable fx:refresh.
    'provider' => [
        'url' => env('FX_PROVIDER_URL', ''), // e.g. https://example.test/latest?base={base}
        'key' => env('FX_PROVIDER_KEY', ''),
        'key_header' => env('FX_PROVIDER_KEY_HEADER', 'Authorization'),
        'key_prefix' => env('FX_PROVIDER_KEY_PREFIX', 'Bearer '),
    ],
];
