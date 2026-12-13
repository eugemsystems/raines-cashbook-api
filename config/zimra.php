<?php

/*
 * ZIMRA fiscalisation (FDMS Fiscal Device Gateway API). Each business registers its own device and keeps its
 * own certificate; nothing here is a secret.
 */
return [
    // Which gateway each environment talks to. "simulator" is this app's own stand-in, for development only.
    'urls' => [
        'test' => env('ZIMRA_TEST_URL', 'https://fdmsapitest.zimra.co.zw'),
        'production' => env('ZIMRA_LIVE_URL', 'https://fdmsapi.zimra.co.zw'),
        'simulator' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/api/v1/zimra-simulator',
    ],

    'simulator' => (bool) env('ZIMRA_SIMULATOR', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),

    // The device model name and version ZIMRA has on record for this software. Customers register their
    // device on ZIMRA's portal against this model, so both must match exactly.
    'model_name' => env('ZIMRA_MODEL_NAME', 'Cashbook'),
    'model_version' => env('ZIMRA_MODEL_VERSION', 'v1'),

    // Used on lines when the business has not set its own HS code.
    'default_hs_code' => env('ZIMRA_DEFAULT_HS_CODE', '99001000'),

    // Currencies a fiscal receipt may be in. An invoice in any other currency is not sent, with a clear message.
    'currencies' => array_values(array_filter(array_map('trim', explode(',', (string) env('ZIMRA_CURRENCIES', 'USD,ZWG'))))),

    'timeout' => 30,
];
