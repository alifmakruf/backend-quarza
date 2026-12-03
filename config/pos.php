<?php

return [
    /*
    |--------------------------------------------------------------------------
    | PARAMETER OPERASIONAL POS & KASIR QUARZA (Dapat disesuaikan)
    |--------------------------------------------------------------------------
    */

    // Tarif PPN default (0.11 = 11%). Ubah sesuai kebijakan pajak yang berlaku.
    'ppn_rate' => (float) env('POS_PPN_RATE', 0.11),

    // Batas minimal akumulasi belanja (IDR) agar pelanggan berstatus VIP Member.
    'vip_threshold' => (int) env('POS_VIP_THRESHOLD', 3000000),

    // Batas stok minimal sebelum produk ditandai "Menipis" di halaman stok.
    'low_stock_threshold' => (int) env('POS_LOW_STOCK_THRESHOLD', 5),

    // Kurangi stok otomatis saat pembayaran lunas di kasir.
    // Set false jika pengurangan stok ditangani sepenuhnya oleh sistem gudang eksternal.
    'deduct_stock_on_paid' => filter_var(env('POS_DEDUCT_STOCK_ON_PAID', true), FILTER_VALIDATE_BOOL),

    // Izinkan endpoint demo login cepat (misal tombol "Sign in with Google" pada mode demo).
    'allow_demo_login' => filter_var(env('POS_ALLOW_DEMO_LOGIN', true), FILTER_VALIDATE_BOOL),

    // Masa berlaku token API dalam hari.
    'token_ttl_days' => (int) env('POS_TOKEN_TTL_DAYS', 30),

    // Prefix penomoran dokumen POS
    'order_prefix' => env('POS_ORDER_PREFIX', 'SLS'),
    'spk_prefix' => env('POS_SPK_PREFIX', 'OGN'),
    'paid_trx_prefix' => env('POS_PAID_TRX_PREFIX', 'TRX'),
    'cancel_trx_prefix' => env('POS_CANCEL_TRX_PREFIX', 'BTL'),

    // Informasi identitas toko (ditampilkan pada struk & pengaturan)
    'store' => [
        'name' => env('POS_STORE_NAME', 'QUARZA'),
        'tagline' => env('POS_STORE_TAGLINE', 'Furniture & Living'),
        'branch' => env('POS_STORE_BRANCH', 'Flagship Showroom - Senopati'),
        'address' => env('POS_STORE_ADDRESS', 'Jl. Senopati No. 42, Kebayoran Baru, Jakarta Selatan'),
        'phone' => env('POS_STORE_PHONE', '(021) 7278-1829'),
        'npwp' => env('POS_STORE_NPWP', '01.890.342.1-012.000'),
        'whatsapp' => env('POS_STORE_WHATSAPP', '+62 811-9988-7766'),
        'footer' => [
            'Terima kasih telah mempercayakan hunian Anda pada QUARZA',
            'Garansi konstruksi & rangka 2 tahun - Harap simpan struk ini',
        ],
    ],
];
