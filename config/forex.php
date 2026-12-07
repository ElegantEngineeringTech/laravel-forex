<?php

declare(strict_types=1);

// config for Finller/Forex

use Brick\Math\RoundingMode;
use Elegantly\Forex\Integrations\ExchangeRateApiFree\ExchangeRateApiFreeConnector;

return [

    /**
     * Rounding mode used when converting money
     */
    'rounding_mode' => RoundingMode::HalfUp,

    'cache' => [
        'enabled' => true,
        'driver' => env('FOREX_CACHE_DRIVER', env('CACHE_STORE', env('CACHE_DRIVER', 'file'))),
        'expiry_seconds' => 86_400,
    ],

    'rate_limit' => [
        'enabled' => false,
        'driver' => env('FOREX_RATE_LIMIT_DRIVER', env('CACHE_STORE', env('CACHE_DRIVER', 'file'))),
        'every_seconds' => 3_600,
    ],

    'client' => ExchangeRateApiFreeConnector::class,

    'clients' => [
        'exchange-rate-api' => [
            'base_url' => env('EXCHANGE_RATE_API_BASE_URL'),
            'token' => env('EXCHANGE_RATE_API_TOKEN'),
        ],
        'exchange-rate-api-free' => [
            'base_url' => env('EXCHANGE_RATE_API_FREE_BASE_URL'),
        ],
        'frankfurter' => [
            'base_url' => env('FRANKFURTER_BASE_URL'),
        ],
    ],

];
