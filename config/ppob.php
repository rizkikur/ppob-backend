<?php

return [
    'manual_topup_destination' => [
        'bank_name' => env('MANUAL_TOPUP_BANK_NAME', 'BCA'),
        'account_number' => env('MANUAL_TOPUP_ACCOUNT_NUMBER'),
        'account_name' => env('MANUAL_TOPUP_ACCOUNT_NAME'),
    ],

    'transaction_sku_aliases' => [
        'TELKOMSEL-5' => 'TSEL5K',
        'TLS-5000' => 'TSEL5K',
        'TELKOMSEL-10' => 'TSEL10K',
        'TLS-10000' => 'TSEL10K',
        'TELKOMSEL-20' => 'TSEL20K',
        'TLS-20000' => 'TSEL20K',
        'TELKOMSEL-50' => 'TSEL50K',
        'TLS-50000' => 'TSEL50K',
        'TELKOMSEL-100' => 'TSEL100K',
        'TLS-100000' => 'TSEL100K',
    ],

    'sandbox' => [
        'enabled' => (bool) env('PPOB_SANDBOX_ENABLED', false),
        'local_routing_qa' => (bool) env('PPOB_LOCAL_ROUTING_QA', false),
        'callback_delay_seconds' => 10,
        'destinations' => [
            'TELKOMSEL' => ['success' => '081380312000', 'failed' => '081380312001', 'pending' => '081380312004', 'callback_failed' => '081380312005', 'callback_success' => '081380312003'],
            'INDOSAT' => ['success' => '085700000000', 'failed' => '085700000001', 'pending' => '085700000004', 'callback_failed' => '085700000005', 'callback_success' => '085700000003'],
            'XL' => ['success' => '081700000000', 'failed' => '081700000001', 'pending' => '081700000004', 'callback_failed' => '081700000005', 'callback_success' => '081700000003'],
            'PLN' => ['success' => '12000000001', 'failed' => '12000000002', 'pending' => '12000000004', 'callback_failed' => '12000000005', 'callback_success' => '12000000003'],
            'PDAM' => ['success' => '91000001', 'failed' => '91000002', 'pending' => '91000004', 'callback_failed' => '91000005', 'callback_success' => '91000003'],
            'BPJS' => ['success' => '9900000000000001', 'failed' => '9900000000000002', 'pending' => '9900000000000004', 'callback_failed' => '9900000000000005', 'callback_success' => '9900000000000003'],
            'DANA' => ['success' => '081900000001', 'failed' => '081900000002', 'pending' => '081900000004', 'callback_failed' => '081900000005', 'callback_success' => '081900000003'],
        ],
        'products' => [
            'SBX-TSEL-PULSA' => ['operator' => 'TELKOMSEL', 'category' => 'pulsa', 'type' => 'prepaid'],
            'SBX-ISAT-DATA' => ['operator' => 'INDOSAT', 'category' => 'paket_data', 'type' => 'prepaid'],
            'SBX-XL-PULSA' => ['operator' => 'XL', 'category' => 'pulsa', 'type' => 'prepaid'],
            'PLN-SBX-TOKEN' => ['operator' => 'PLN', 'category' => 'token_listrik', 'type' => 'prepaid'],
            'PLN-SBX-TAGIHAN' => ['operator' => 'PLN', 'category' => 'tagihan_listrik', 'type' => 'postpaid'],
            'SBX-PDAM-TAGIHAN' => ['operator' => 'PDAM', 'category' => 'pdam', 'type' => 'postpaid'],
            'SBX-BPJS-TAGIHAN' => ['operator' => 'BPJS', 'category' => 'bpjs', 'type' => 'postpaid'],
            'SBX-DANA-OPEN' => ['operator' => 'DANA', 'category' => 'emoney', 'type' => 'prepaid'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | OTP Configuration
    |--------------------------------------------------------------------------
    | Driver OTP yang digunakan untuk mengirim kode verifikasi via WhatsApp.
    | Pilihan: 'fonnte' | 'wabiz'
    */
    'otp' => [
        'driver' => env('OTP_DRIVER', 'fonnte'),
        'log_local_codes' => (bool) env('OTP_LOG_LOCAL_CODES', false),

        'fonnte' => [
            'token' => env('FONNTE_TOKEN'),
            'api_url' => env('FONNTE_API_URL', 'https://api.fonnte.com/send'),
        ],

        'wabiz' => [
            'api_url' => env('WABIZ_API_URL'),
            'token' => env('WABIZ_TOKEN'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Gateway Configuration
    |--------------------------------------------------------------------------
    | Driver payment gateway untuk top-up wallet.
    | Pilihan: 'midtrans' | 'xendit'
    */
    'payment_gateways' => [
        'midtrans' => [
            'server_key' => env('MIDTRANS_SERVER_KEY'),
            'client_key' => env('MIDTRANS_CLIENT_KEY'),
            'is_sandbox' => env('MIDTRANS_IS_SANDBOX', true),
            'api_url' => env('MIDTRANS_API_URL', 'https://api.midtrans.com'),
        ],

        'xendit' => [
            'secret_key' => env('XENDIT_SECRET_KEY'),
            'api_url' => env('XENDIT_API_URL', 'https://api.xendit.co'),
            'webhook_key' => env('XENDIT_WEBHOOK_KEY'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | PPOB Provider Configuration
    |--------------------------------------------------------------------------
    | Konfigurasi webhook secret per provider untuk validasi HMAC.
    | Credential API provider disimpan terenkripsi di tabel 'providers'.
    */
    'providers' => [
        'telkomsel' => [
            'webhook_secret' => env('PPOB_TELKOMSEL_WEBHOOK_SECRET'),
        ],
        'indosat' => [
            'webhook_secret' => env('PPOB_INDOSAT_WEBHOOK_SECRET'),
        ],
        'xl' => [
            'webhook_secret' => env('PPOB_XL_WEBHOOK_SECRET'),
        ],
        'pln' => [
            'webhook_secret' => env('PPOB_PLN_WEBHOOK_SECRET'),
        ],
        'pdam' => [
            'webhook_secret' => env('PPOB_PDAM_WEBHOOK_SECRET'),
        ],
        'mlink' => [
            'client_id' => env('PPOB_MLINK_CLIENT_ID', 'xymetri'),
            'password' => env('PPOB_MLINK_PASSWORD'),
            'secret_key' => env('PPOB_MLINK_SECRET_KEY'),
            'api_url' => env('PPOB_MLINK_API_URL', 'https://gateway.m-link.id/json'),
            'ca_bundle' => env('PPOB_MLINK_CA_BUNDLE'),
            'webhook_secret' => env('PPOB_MLINK_WEBHOOK_SECRET'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Transaction Settings
    |--------------------------------------------------------------------------
    */
    'transaction' => [
        'idempotency_key_ttl_days' => 30, // Hari sebelum idempotency key dibersihkan
    ],

    /*
    |--------------------------------------------------------------------------
    | Inquiry Settings
    |--------------------------------------------------------------------------
    */
    'inquiry' => [
        'expire_minutes' => 10, // Inquiry kedaluwarsa setelah 10 menit
    ],

    /*
    |--------------------------------------------------------------------------
    | Provider Queue Configuration (ADR-002)
    |--------------------------------------------------------------------------
    | Pemetaan queue Horizon & worker limit per supplier PPOB.
    */
    'queues' => [
        'default' => 'transactions',
        'suppliers' => [
            'telkomsel' => [
                'queue' => 'supplier_telkomsel',
                'max_workers' => 100,
                'timeout' => 60,
            ],
            'indosat' => [
                'queue' => 'supplier_indosat',
                'max_workers' => 50,
                'timeout' => 60,
            ],
            'xl' => [
                'queue' => 'supplier_xl',
                'max_workers' => 50,
                'timeout' => 60,
            ],
            'pln' => [
                'queue' => 'supplier_pln',
                'max_workers' => 30,
                'timeout' => 60,
            ],
            'pdam' => [
                'queue' => 'supplier_pdam',
                'max_workers' => 20,
                'timeout' => 60,
            ],
            'mlink' => [
                'queue' => 'supplier_mlink',
                'max_workers' => 30,
                'timeout' => 60,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Failover Routing Configuration (ADR-004)
    |--------------------------------------------------------------------------
    */
    'routing' => [
        'default_user_allow_failover' => env('PPOB_ROUTING_DEFAULT_FAILOVER', true),
        'default_user_failover_policy' => env('PPOB_ROUTING_DEFAULT_POLICY', 'same_category'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Operational Bot & Webhook Alert Configuration
    |--------------------------------------------------------------------------
    | Pengaturan notifikasi bot Telegram/Discord saat terjadi anomali sistem:
    | - Circuit Breaker Tripped (OPEN)
    | - Saldo Provider Menipis (< Threshold)
    | - Semua Rute Failover Habis / Gagal
    */
    'alerts' => [
        'enabled' => env('OPERATIONAL_ALERTS_ENABLED', true),
        'channel' => env('OPERATIONAL_ALERTS_CHANNEL', 'log'), // 'telegram' | 'webhook' | 'log'
        'cooldown_seconds' => (int) env('OPERATIONAL_ALERTS_COOLDOWN', 300), // 5 menit anti-spam throttle

        'telegram' => [
            'bot_token' => env('TELEGRAM_BOT_TOKEN'),
            'chat_id' => env('TELEGRAM_CHAT_ID'),
        ],

        'webhook' => [
            'url' => env('ALERT_WEBHOOK_URL'),
        ],
    ],

];
