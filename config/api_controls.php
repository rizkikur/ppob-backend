<?php

return [
    'maintenance_message' => env('API_MAINTENANCE_MESSAGE', 'Layanan API sedang dalam pemeliharaan. Silakan coba kembali beberapa saat lagi.'),
    'controls' => [
        'app' => [
            'label' => 'API Aplikasi (Global)',
            'description' => 'Sakelar darurat untuk semua endpoint aplikasi. Request baru ditolak; transaksi yang sudah diterima dan antrean tetap berjalan.',
            'group' => 'Aplikasi',
        ],
        'app.auth' => [
            'label' => 'Autentikasi & akun',
            'description' => 'OTP, registrasi, login, profil, sesi, dan PIN.',
            'group' => 'Aplikasi',
        ],
        'app.wallet' => [
            'label' => 'Wallet & top-up',
            'description' => 'Saldo, mutasi, pembuatan top-up, dan bukti transfer.',
            'group' => 'Aplikasi',
        ],
        'app.catalog' => [
            'label' => 'Katalog & inquiry',
            'description' => 'Daftar produk, kategori, dan inquiry tagihan.',
            'group' => 'Aplikasi',
        ],
        'app.transactions' => [
            'label' => 'Transaksi aplikasi',
            'description' => 'Pembuatan transaksi aplikasi dan riwayat/status transaksi.',
            'group' => 'Aplikasi',
        ],
        'app.account' => [
            'label' => 'Fitur akun lainnya',
            'description' => 'Beranda, promo, favorit, dan notifikasi.',
            'group' => 'Aplikasi',
        ],
        'partner' => [
            'label' => 'API Partner (Global)',
            'description' => 'Sakelar untuk seluruh API H2H Partner.',
            'group' => 'Partner',
        ],
        'partner.balance' => [
            'label' => 'Saldo Partner',
            'description' => 'Endpoint saldo deposit Partner.',
            'group' => 'Partner',
        ],
        'partner.catalog' => [
            'label' => 'Katalog Partner',
            'description' => 'Pricelist yang tersedia bagi Partner.',
            'group' => 'Partner',
        ],
        'partner.transactions' => [
            'label' => 'Transaksi Partner',
            'description' => 'Pembuatan transaksi H2H dan pengecekan statusnya.',
            'group' => 'Partner',
        ],
        'webhooks' => [
            'label' => 'Webhook masuk',
            'description' => 'Callback pembayaran dan supplier. Terpisah dari sakelar API aplikasi dan Partner.',
            'group' => 'Integrasi',
        ],
    ],
];
