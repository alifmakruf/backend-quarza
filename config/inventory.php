<?php

return [
    /*
    |--------------------------------------------------------------------------
    | PARAMETER INTEGRASI API STOK BARANG EKSTERNAL
    |--------------------------------------------------------------------------
    | Ubah INVENTORY_DRIVER ke 'external' saat API stok barang dari backend
    | lain sudah siap, lalu isi INVENTORY_API_BASE_URL dan INVENTORY_API_TOKEN.
    */
    'driver' => env('INVENTORY_DRIVER', 'local'), // 'local' | 'external'

    'external' => [
        'base_url' => rtrim((string) env('INVENTORY_API_BASE_URL', ''), '/'),
        'api_token' => env('INVENTORY_API_TOKEN', ''),
        'timeout_seconds' => (int) env('INVENTORY_API_TIMEOUT', 5),
        'cache_ttl_seconds' => (int) env('INVENTORY_CACHE_TTL', 30),

        // Fallback ke database lokal jika API eksternal sedang down/timeout
        'fallback_to_local' => filter_var(env('INVENTORY_FALLBACK_LOCAL', true), FILTER_VALIDATE_BOOL),

        // Endpoint relatif pada API stok eksternal
        'endpoints' => [
            'list' => env('INVENTORY_ENDPOINT_LIST', '/products'),
            'detail' => env('INVENTORY_ENDPOINT_DETAIL', '/products/{identifier}'),
            'adjust_stock' => env('INVENTORY_ENDPOINT_ADJUST', '/products/{identifier}/stock'),
            'deduct_stock' => env('INVENTORY_ENDPOINT_DEDUCT', '/stocks/deduct'),
        ],

        // Pemetaan field response JSON dari API eksternal ke format standar QUARZA
        'field_map' => [
            'id' => env('INVENTORY_MAP_ID', 'id'),
            'code' => env('INVENTORY_MAP_CODE', 'code'),
            'sku' => env('INVENTORY_MAP_SKU', 'sku'),
            'name' => env('INVENTORY_MAP_NAME', 'name'),
            'category' => env('INVENTORY_MAP_CATEGORY', 'category'),
            'size' => env('INVENTORY_MAP_SIZE', 'size'),
            'price' => env('INVENTORY_MAP_PRICE', 'price'),
            'stock' => env('INVENTORY_MAP_STOCK', 'stock'),
            'color' => env('INVENTORY_MAP_COLOR', 'color'),
            'tag' => env('INVENTORY_MAP_TAG', 'tag'),
            'image' => env('INVENTORY_MAP_IMAGE', 'image'),
        ],
    ],
];
