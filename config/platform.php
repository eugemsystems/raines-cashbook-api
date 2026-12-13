<?php

/*
|--------------------------------------------------------------------------
| Platform Defaults
|--------------------------------------------------------------------------
|
| Product-level defaults for the bookkeeping SaaS (docs/SAAS-BACKEND-PLAN.md).
| Money is ALWAYS handled as integer minor units; `currencies` is the one place
| that says how many decimal places each currency has. Add a currency here and
| App\Support\Money\Currency picks it up — no code change.
|
*/

return [

    // Base currency for new businesses and for platform pricing (plans are priced in this).
    'default_currency' => env('PLATFORM_DEFAULT_CURRENCY', 'USD'),

    // Default IANA timezone for new businesses. "Today"/"this month" are evaluated in the business's own timezone.
    'default_timezone' => env('PLATFORM_DEFAULT_TIMEZONE', 'Africa/Harare'),

    // Largest single amount accepted, in minor units (10^13 ≈ 100 billion of a 2-decimal currency).
    'max_amount_minor' => 10_000_000_000_000,

    /*
     * Supported currencies: ISO-4217 code => [decimal places, symbol, name].
     * ZWG is the Zimbabwe Gold (ZiG), ISO 4217 numeric 924.
     */
    'currencies' => [
        'USD' => ['exponent' => 2, 'symbol' => '$', 'name' => 'US dollar'],
        'ZWG' => ['exponent' => 2, 'symbol' => 'ZiG', 'name' => 'Zimbabwe Gold'],
        'ZAR' => ['exponent' => 2, 'symbol' => 'R', 'name' => 'South African rand'],
        'EUR' => ['exponent' => 2, 'symbol' => '€', 'name' => 'Euro'],
        'GBP' => ['exponent' => 2, 'symbol' => '£', 'name' => 'Pound sterling'],
        'BWP' => ['exponent' => 2, 'symbol' => 'P', 'name' => 'Botswana pula'],
        'ZMW' => ['exponent' => 2, 'symbol' => 'K', 'name' => 'Zambian kwacha'],
        'MZN' => ['exponent' => 2, 'symbol' => 'MT', 'name' => 'Mozambican metical'],
        'KES' => ['exponent' => 2, 'symbol' => 'KSh', 'name' => 'Kenyan shilling'],
        'NGN' => ['exponent' => 2, 'symbol' => '₦', 'name' => 'Nigerian naira'],
        'GHS' => ['exponent' => 2, 'symbol' => 'GH₵', 'name' => 'Ghanaian cedi'],
        'INR' => ['exponent' => 2, 'symbol' => '₹', 'name' => 'Indian rupee'],
    ],

    // Origin of the separate client (React) app — used in emailed links.
    'client_url' => env('APP_CLIENT_URL'),

];
