<?php

return [
    'name' => env('APP_NAME', 'EcommerceLaravel'),
    'env' => env('APP_ENV', 'development'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost:8080'),
    'timezone' => 'UTC',
    'key' => env('APP_KEY', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA='),
    'cipher' => 'AES-256-CBC',
    'jwt_secret' => env('JWT_SECRET', 'dev-super-secret-change-in-production-32chars'),
    'access_token_ttl' => (int) env('ACCESS_TOKEN_TTL_SECONDS', 900),
    'refresh_token_ttl' => (int) env('REFRESH_TOKEN_TTL_SECONDS', 604800),
    'payment_mock_base_url' => env('PAYMENT_MOCK_BASE_URL', 'http://localhost:4001'),
    'stripe_webhook_secret' => env('STRIPE_WEBHOOK_SECRET', 'whsec_mock_stripe_secret'),
    'adyen_hmac_secret' => env('ADYEN_HMAC_SECRET', 'whsec_mock_adyen_secret'),
    'order_expiry_minutes' => (int) env('ORDER_EXPIRY_MINUTES', 15),
    'meilisearch_host' => env('MEILISEARCH_HOST', ''),
    'meilisearch_key' => env('MEILISEARCH_KEY', ''),
];
