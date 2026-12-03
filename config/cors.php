<?php

$defaultOrigins = [
    'https://pos-kasir-orcin.vercel.app',
    'https://pos-salesv2.vercel.app',
    'http://localhost:5173',
    'http://localhost:5174',
    'http://127.0.0.1:5173',
    'http://127.0.0.1:5174',
];

$extraOrigins = array_values(array_filter(array_map(
    static fn (string $origin): string => trim($origin),
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
)));

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_unique([...$defaultOrigins, ...$extraOrigins])),

    'allowed_origins_patterns' => [
        // Izinkan preview deployment Vercel milik proyek POS jika dibutuhkan
        '#^https://pos-(kasir|salesv2).*\.vercel\.app$#',
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 86400,

    'supports_credentials' => false,
];
