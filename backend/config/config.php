<?php

declare(strict_types=1);

$baseDir = dirname(__DIR__);

return [
    'app_name' => 'ENEB Marketplace API',
    'env' => getenv('APP_ENV') ?: 'development',
    'db_path' => getenv('DB_PATH') ?: $baseDir . '/database/marketplace.sqlite',
    'assets_dir' => $baseDir . '/public/assets',
    'allowed_origins' => array_filter(array_map('trim', explode(',', getenv('CORS_ORIGINS') ?: 'http://localhost:5173,http://127.0.0.1:5173'))),
    'session' => [
        'cookie_name' => 'eneb_session',
        'guest_cookie_name' => 'eneb_guest',
        'ttl_seconds' => 60 * 60 * 24 * 14, // 14 days
        'guest_ttl_seconds' => 60 * 60 * 24 * 30, // 30 days
        'cookie_secure' => filter_var(getenv('COOKIE_SECURE') ?: 'false', FILTER_VALIDATE_BOOLEAN),
        'cookie_samesite' => 'Lax',
    ],
    'reservation_ttl_seconds' => 60 * 15, // 15 minutes to complete simulated payment
    'vault_secret' => getenv('VAULT_SECRET') ?: 'dev-eneb-vault-secret-change-in-production-32b-key!',
    'default_currency' => 'EUR',
];
