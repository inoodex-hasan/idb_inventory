<?php

return [
    'steadfast' => [
        'base_url' => env('STEADFAST_BASE_URL', 'https://portal.packzy.com/api/v1'),
        'api_key' => env('STEADFAST_API_KEY', ''),
        'secret_key' => env('STEADFAST_SECRET_KEY', ''),
    ],
    'pathao' => [
        'base_url' => env('PATHAO_BASE_URL', 'https://api-hermes.pathao.com'),
        'client_id' => env('PATHAO_CLIENT_ID', ''),
        'client_secret' => env('PATHAO_CLIENT_SECRET', ''),
        'username' => env('PATHAO_USERNAME', ''),
        'password' => env('PATHAO_PASSWORD', ''),
        'store_id' => env('PATHAO_STORE_ID', ''),
    ],
    'redx' => [
        'base_url' => env('REDX_BASE_URL', 'https://openapi.redx.com.bd/v1.0.0-beta'),
        'access_token' => env('REDX_ACCESS_TOKEN', ''),
    ],
    'fraud_check' => [
        'provider' => env('FRAUD_CHECK_PROVIDER', 'bdcourier'),
        'api_url' => env('FRAUD_CHECK_API_URL', 'https://bdcourier.com/api/courier-check'),
        'api_key' => env('FRAUD_CHECK_API_KEY', ''),
        'cache_minutes' => (int) env('FRAUD_CHECK_CACHE_MINUTES', 60),
    ],
    'webhook_secret' => env('COURIER_WEBHOOK_SECRET', ''),
];
