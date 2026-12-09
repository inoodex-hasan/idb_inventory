<?php

return [
    'store_id' => env('SSLCZ_STORE_ID', ''),
    'store_password' => env('SSLCZ_STORE_PASSWORD', ''),
    'sandbox' => env('SSLCZ_SANDBOX', true),
    'frontend_url' => env('SSLCZ_FRONTEND_URL', 'http://localhost:3000'),
    'api_url' => env('SSLCZ_SANDBOX', true)
        ? 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
        : 'https://securepay.sslcommerz.com/gwprocess/v4/api.php',
    'validation_url' => env('SSLCZ_SANDBOX', true)
        ? 'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php'
        : 'https://securepay.sslcommerz.com/validator/api/validationserverAPI.php',
];
