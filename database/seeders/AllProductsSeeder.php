<?php

namespace Database\Seeders;

use App\Domain\Ppob\Models\ProductSupplierRoute;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use Illuminate\Database\Seeder;

class AllProductsSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Kategori Produk
        $categoriesData = [
            ['name' => 'Pulsa',           'code' => 'pulsa',           'sort_order' => 1],
            ['name' => 'Paket Data',      'code' => 'paket_data',      'sort_order' => 2],
            ['name' => 'Token Listrik',   'code' => 'token_listrik',   'sort_order' => 3],
            ['name' => 'Tagihan Listrik', 'code' => 'tagihan_listrik', 'sort_order' => 4],
            ['name' => 'E-Money',         'code' => 'emoney',          'sort_order' => 5],
            ['name' => 'PDAM',            'code' => 'pdam',            'sort_order' => 6],
            ['name' => 'BPJS Kesehatan',  'code' => 'bpjs',            'sort_order' => 7],
            ['name' => 'Voucher Game',    'code' => 'game',            'sort_order' => 8],
        ];

        $cats = [];
        foreach ($categoriesData as $c) {
            $cats[$c['code']] = ProductCategory::updateOrCreate(['code' => $c['code']], $c);
        }

        // 2. Providers
        $providersData = [
            ['name' => 'Telkomsel', 'code' => 'telkomsel', 'driver' => 'TelkomselDriver'],
            ['name' => 'Indosat',   'code' => 'indosat',   'driver' => 'IndosatDriver'],
            ['name' => 'XL Axiata', 'code' => 'xl',        'driver' => 'XlDriver'],
            ['name' => 'PLN',       'code' => 'pln',       'driver' => 'PlnDriver'],
            ['name' => 'PDAM',      'code' => 'pdam',      'driver' => 'PdamDriver'],
            ['name' => 'BPJS',      'code' => 'bpjs',      'driver' => 'PdamDriver'],
            ['name' => 'DANA',      'code' => 'dana',      'driver' => 'MLinkGatewayDriver'],
            ['name' => 'GoPay',     'code' => 'gopay',     'driver' => 'MLinkGatewayDriver'],
            ['name' => 'OVO',       'code' => 'ovo',       'driver' => 'MLinkGatewayDriver'],
            ['name' => 'ShopeePay', 'code' => 'shopeepay', 'driver' => 'MLinkGatewayDriver'],
            ['name' => 'LinkAja',   'code' => 'linkaja',   'driver' => 'MLinkGatewayDriver'],
            ['name' => 'Mobile Legends', 'code' => 'mlbb', 'driver' => 'MLinkGatewayDriver'],
            ['name' => 'Free Fire', 'code' => 'freefire',  'driver' => 'MLinkGatewayDriver'],
            ['name' => 'PUBG Mobile', 'code' => 'pubgm',   'driver' => 'MLinkGatewayDriver'],
            ['name' => 'Genshin Impact', 'code' => 'genshin', 'driver' => 'MLinkGatewayDriver'],
            ['name' => 'M-Link Gateway', 'code' => 'mlink', 'driver' => 'MLinkGatewayDriver'],
        ];

        $provs = [];
        foreach ($providersData as $p) {
            $provs[$p['code']] = Provider::updateOrCreate(
                ['code' => $p['code']],
                array_merge($p, [
                    'queue_name' => 'supplier_'.$p['code'],
                    'max_workers' => 10,
                    'is_active' => true,
                ])
            );
        }

        $mlink = $provs['mlink'];

        // 3. Produk Lengkap
        $products = [
            // ─── Paket Data Indosat ──────────────────────────────────────
            [
                'cat' => 'paket_data', 'prov' => 'indosat',
                'sku' => 'ISAT_DATA_3GB', 'name' => 'Freedom internet 3GB/1hr',
                'desc' => 'Kuota utama 3GB 24 jam',
                'type' => Product::TYPE_PREPAID, 'base' => 1100000, 'fee' => 100000,
            ],
            [
                'cat' => 'paket_data', 'prov' => 'indosat',
                'sku' => 'ISAT_DATA_9GB', 'name' => 'Freedom internet 9GB/1hr',
                'desc' => 'Kuota utama 9GB 24 jam',
                'type' => Product::TYPE_PREPAID, 'base' => 2350000, 'fee' => 150000,
            ],
            [
                'cat' => 'paket_data', 'prov' => 'indosat',
                'sku' => 'ISAT_DATA_15GB', 'name' => 'Freedom internet 15GB/30hr',
                'desc' => 'Kuota utama 15GB 24 jam 30 hari',
                'type' => Product::TYPE_PREPAID, 'base' => 5200000, 'fee' => 300000,
            ],
            [
                'cat' => 'paket_data', 'prov' => 'indosat',
                'sku' => 'ISAT_DATA_30GB', 'name' => 'Freedom internet 30GB/30hr',
                'desc' => 'Kuota utama 30GB 24 jam 30 hari',
                'type' => Product::TYPE_PREPAID, 'base' => 9500000, 'fee' => 500000,
            ],

            // ─── Paket Data Telkomsel ───────────────────────────────────
            [
                'cat' => 'paket_data', 'prov' => 'telkomsel',
                'sku' => 'TSEL_DATA_10GB', 'name' => 'InternetMAX 10GB/30hr',
                'desc' => 'Kuota utama 8GB + 2GB Lokal 30 hari',
                'type' => Product::TYPE_PREPAID, 'base' => 4300000, 'fee' => 200000,
            ],
            [
                'cat' => 'paket_data', 'prov' => 'telkomsel',
                'sku' => 'TSEL_DATA_25GB', 'name' => 'GigaMAX 25GB/30hr',
                'desc' => 'Kuota utama 20GB + 5GB MAXstream 30 hari',
                'type' => Product::TYPE_PREPAID, 'base' => 8200000, 'fee' => 300000,
            ],
            [
                'cat' => 'paket_data', 'prov' => 'telkomsel',
                'sku' => 'TSEL_DATA_35GB', 'name' => 'Combo SAKTI 35GB/30hr',
                'desc' => 'Kuota utama 35GB + Telp & SMS Unlimited 30 hari',
                'type' => Product::TYPE_PREPAID, 'base' => 11000000, 'fee' => 500000,
            ],

            // ─── Paket Data XL ──────────────────────────────────────────
            [
                'cat' => 'paket_data', 'prov' => 'xl',
                'sku' => 'XL_DATA_10GB', 'name' => 'Xtra Combo Flex 10GB/30hr',
                'desc' => 'Kuota utama 10GB 24 jam 30 hari',
                'type' => Product::TYPE_PREPAID, 'base' => 4000000, 'fee' => 200000,
            ],
            [
                'cat' => 'paket_data', 'prov' => 'xl',
                'sku' => 'XL_DATA_20GB', 'name' => 'Xtra Combo Flex 20GB/30hr',
                'desc' => 'Kuota utama 20GB 24 jam 30 hari',
                'type' => Product::TYPE_PREPAID, 'base' => 6600000, 'fee' => 300000,
            ],

            // ─── Token Listrik PLN ───────────────────────────────────────
            [
                'cat' => 'token_listrik', 'prov' => 'pln',
                'sku' => 'PLN20', 'name' => 'PLN Token Rp 20.000',
                'desc' => 'Token Listrik Prabayar PLN 20.000',
                'type' => Product::TYPE_PREPAID, 'base' => 2000000, 'fee' => 50000,
            ],
            [
                'cat' => 'token_listrik', 'prov' => 'pln',
                'sku' => 'PLN50', 'name' => 'PLN Token Rp 50.000',
                'desc' => 'Token Listrik Prabayar PLN 50.000',
                'type' => Product::TYPE_PREPAID, 'base' => 5000000, 'fee' => 50000,
            ],
            [
                'cat' => 'token_listrik', 'prov' => 'pln',
                'sku' => 'PLN100', 'name' => 'PLN Token Rp 100.000',
                'desc' => 'Token Listrik Prabayar PLN 100.000',
                'type' => Product::TYPE_PREPAID, 'base' => 10000000, 'fee' => 50000,
            ],
            [
                'cat' => 'token_listrik', 'prov' => 'pln',
                'sku' => 'PLN200', 'name' => 'PLN Token Rp 200.000',
                'desc' => 'Token Listrik Prabayar PLN 200.000',
                'type' => Product::TYPE_PREPAID, 'base' => 20000000, 'fee' => 50000,
            ],
            [
                'cat' => 'token_listrik', 'prov' => 'pln',
                'sku' => 'PLN500', 'name' => 'PLN Token Rp 500.000',
                'desc' => 'Token Listrik Prabayar PLN 500.000',
                'type' => Product::TYPE_PREPAID, 'base' => 50000000, 'fee' => 50000,
            ],
            [
                'cat' => 'token_listrik', 'prov' => 'pln',
                'sku' => 'PLN1000', 'name' => 'PLN Token Rp 1.000.000',
                'desc' => 'Token Listrik Prabayar PLN 1.000.000',
                'type' => Product::TYPE_PREPAID, 'base' => 100000000, 'fee' => 50000,
            ],

            // ─── Tagihan Listrik Pascabayar PLN ──────────────────────────
            [
                'cat' => 'tagihan_listrik', 'prov' => 'pln',
                'sku' => 'PLNPOST', 'name' => 'PLN Tagihan Pascabayar',
                'desc' => 'Pembayaran Tagihan Listrik PLN Pascabayar Bulanan',
                'type' => Product::TYPE_POSTPAID, 'base' => 0, 'fee' => 250000,
            ],

            // ─── E-Money DANA ───────────────────────────────────────────
            [
                'cat' => 'emoney', 'prov' => 'dana',
                'sku' => 'DNAP20', 'name' => 'DANA Rp 20.000',
                'desc' => 'Top Up Saldo DANA Rp 20.000',
                'type' => Product::TYPE_PREPAID, 'base' => 2000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'dana',
                'sku' => 'DNAP50', 'name' => 'DANA Rp 50.000',
                'desc' => 'Top Up Saldo DANA Rp 50.000',
                'type' => Product::TYPE_PREPAID, 'base' => 5000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'dana',
                'sku' => 'DNAP100', 'name' => 'DANA Rp 100.000',
                'desc' => 'Top Up Saldo DANA Rp 100.000',
                'type' => Product::TYPE_PREPAID, 'base' => 10000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'dana',
                'sku' => 'DNAP200', 'name' => 'DANA Rp 200.000',
                'desc' => 'Top Up Saldo DANA Rp 200.000',
                'type' => Product::TYPE_PREPAID, 'base' => 20000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'dana',
                'sku' => 'DNAP500', 'name' => 'DANA Rp 500.000',
                'desc' => 'Top Up Saldo DANA Rp 500.000',
                'type' => Product::TYPE_PREPAID, 'base' => 50000000, 'fee' => 100000,
            ],

            // ─── E-Money GoPay ──────────────────────────────────────────
            [
                'cat' => 'emoney', 'prov' => 'gopay',
                'sku' => 'GOPAY20', 'name' => 'GoPay Rp 20.000',
                'desc' => 'Top Up Saldo GoPay Rp 20.000',
                'type' => Product::TYPE_PREPAID, 'base' => 2000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'gopay',
                'sku' => 'GOPAY50', 'name' => 'GoPay Rp 50.000',
                'desc' => 'Top Up Saldo GoPay Rp 50.000',
                'type' => Product::TYPE_PREPAID, 'base' => 5000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'gopay',
                'sku' => 'GOPAY100', 'name' => 'GoPay Rp 100.000',
                'desc' => 'Top Up Saldo GoPay Rp 100.000',
                'type' => Product::TYPE_PREPAID, 'base' => 10000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'gopay',
                'sku' => 'GOPAY200', 'name' => 'GoPay Rp 200.000',
                'desc' => 'Top Up Saldo GoPay Rp 200.000',
                'type' => Product::TYPE_PREPAID, 'base' => 20000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'gopay',
                'sku' => 'GOPAY500', 'name' => 'GoPay Rp 500.000',
                'desc' => 'Top Up Saldo GoPay Rp 500.000',
                'type' => Product::TYPE_PREPAID, 'base' => 50000000, 'fee' => 100000,
            ],

            // ─── E-Money OVO ────────────────────────────────────────────
            [
                'cat' => 'emoney', 'prov' => 'ovo',
                'sku' => 'OVO20', 'name' => 'OVO Rp 20.000',
                'desc' => 'Top Up Saldo OVO Rp 20.000',
                'type' => Product::TYPE_PREPAID, 'base' => 2000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'ovo',
                'sku' => 'OVO50', 'name' => 'OVO Rp 50.000',
                'desc' => 'Top Up Saldo OVO Rp 50.000',
                'type' => Product::TYPE_PREPAID, 'base' => 5000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'ovo',
                'sku' => 'OVO100', 'name' => 'OVO Rp 100.000',
                'desc' => 'Top Up Saldo OVO Rp 100.000',
                'type' => Product::TYPE_PREPAID, 'base' => 10000000, 'fee' => 100000,
            ],

            // ─── E-Money ShopeePay & LinkAja ────────────────────────────
            [
                'cat' => 'emoney', 'prov' => 'shopeepay',
                'sku' => 'SPAY20', 'name' => 'ShopeePay Rp 20.000',
                'desc' => 'Top Up Saldo ShopeePay Rp 20.000',
                'type' => Product::TYPE_PREPAID, 'base' => 2000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'shopeepay',
                'sku' => 'SPAY50', 'name' => 'ShopeePay Rp 50.000',
                'desc' => 'Top Up Saldo ShopeePay Rp 50.000',
                'type' => Product::TYPE_PREPAID, 'base' => 5000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'linkaja',
                'sku' => 'LINKAJA20', 'name' => 'LinkAja Rp 20.000',
                'desc' => 'Top Up Saldo LinkAja Rp 20.000',
                'type' => Product::TYPE_PREPAID, 'base' => 2000000, 'fee' => 100000,
            ],
            [
                'cat' => 'emoney', 'prov' => 'linkaja',
                'sku' => 'LINKAJA50', 'name' => 'LinkAja Rp 50.000',
                'desc' => 'Top Up Saldo LinkAja Rp 50.000',
                'type' => Product::TYPE_PREPAID, 'base' => 5000000, 'fee' => 100000,
            ],

            // ─── PDAM & BPJS ────────────────────────────────────────────
            [
                'cat' => 'pdam', 'prov' => 'pdam',
                'sku' => 'PDAM_KOTA', 'name' => 'PDAM Kota Surabaya & DKI Jakarta',
                'desc' => 'Tagihan PDAM Air Bersih Wilayah Barat',
                'type' => Product::TYPE_POSTPAID, 'base' => 0, 'fee' => 250000,
            ],
            [
                'cat' => 'pdam', 'prov' => 'pdam',
                'sku' => 'PDAM_KAB', 'name' => 'PDAM Tirta Moedal Semarang & Wilayah Timur',
                'desc' => 'Tagihan PDAM Air Bersih Wilayah Timur',
                'type' => Product::TYPE_POSTPAID, 'base' => 0, 'fee' => 250000,
            ],
            [
                'cat' => 'bpjs', 'prov' => 'bpjs',
                'sku' => 'BPJSKES', 'name' => 'BPJS Kesehatan',
                'desc' => 'Iuran Wajib BPJS Kesehatan Keluarga',
                'type' => Product::TYPE_POSTPAID, 'base' => 0, 'fee' => 250000,
            ],

            // ─── Game: Mobile Legends ───────────────────────────────────
            [
                'cat' => 'game', 'prov' => 'mlbb',
                'sku' => 'MLBB_86', 'name' => '86 Diamonds Mobile Legends',
                'desc' => '86 Diamonds Fast In-Game Delivery',
                'type' => Product::TYPE_PREPAID, 'base' => 2200000, 'fee' => 150000,
            ],
            [
                'cat' => 'game', 'prov' => 'mlbb',
                'sku' => 'MLBB_172', 'name' => '172 Diamonds Mobile Legends',
                'desc' => '172 Diamonds Fast In-Game Delivery',
                'type' => Product::TYPE_PREPAID, 'base' => 4400000, 'fee' => 250000,
            ],
            [
                'cat' => 'game', 'prov' => 'mlbb',
                'sku' => 'MLBB_257', 'name' => '257 Diamonds Mobile Legends',
                'desc' => '257 Diamonds Fast In-Game Delivery',
                'type' => Product::TYPE_PREPAID, 'base' => 6600000, 'fee' => 350000,
            ],
            [
                'cat' => 'game', 'prov' => 'mlbb',
                'sku' => 'MLBB_706', 'name' => '706 Diamonds Mobile Legends',
                'desc' => '706 Diamonds Fast In-Game Delivery',
                'type' => Product::TYPE_PREPAID, 'base' => 18000000, 'fee' => 500000,
            ],
            [
                'cat' => 'game', 'prov' => 'mlbb',
                'sku' => 'MLBB_WP', 'name' => 'Weekly Diamond Pass Mobile Legends',
                'desc' => 'Weekly Pass 210 Diamonds + StarLight Point',
                'type' => Product::TYPE_PREPAID, 'base' => 2700000, 'fee' => 150000,
            ],

            // ─── Game: Free Fire ────────────────────────────────────────
            [
                'cat' => 'game', 'prov' => 'freefire',
                'sku' => 'FF_70', 'name' => '70 Diamonds Free Fire',
                'desc' => '70 Diamonds Garena Free Fire',
                'type' => Product::TYPE_PREPAID, 'base' => 950000, 'fee' => 100000,
            ],
            [
                'cat' => 'game', 'prov' => 'freefire',
                'sku' => 'FF_140', 'name' => '140 Diamonds Free Fire',
                'desc' => '140 Diamonds Garena Free Fire',
                'type' => Product::TYPE_PREPAID, 'base' => 1900000, 'fee' => 100000,
            ],
            [
                'cat' => 'game', 'prov' => 'freefire',
                'sku' => 'FF_355', 'name' => '355 Diamonds Free Fire',
                'desc' => '355 Diamonds Garena Free Fire',
                'type' => Product::TYPE_PREPAID, 'base' => 4800000, 'fee' => 200000,
            ],

            // ─── Game: PUBG Mobile ──────────────────────────────────────
            [
                'cat' => 'game', 'prov' => 'pubgm',
                'sku' => 'PUBG_60', 'name' => '60 Unknown Cash (UC)',
                'desc' => '60 UC PUBG Mobile Global',
                'type' => Product::TYPE_PREPAID, 'base' => 1400000, 'fee' => 100000,
            ],
            [
                'cat' => 'game', 'prov' => 'pubgm',
                'sku' => 'PUBG_325', 'name' => '325 Unknown Cash (UC)',
                'desc' => '300 + 25 Bonus UC PUBG Mobile',
                'type' => Product::TYPE_PREPAID, 'base' => 7200000, 'fee' => 300000,
            ],

            // ─── Game: Genshin Impact ───────────────────────────────────
            [
                'cat' => 'game', 'prov' => 'genshin',
                'sku' => 'GI_60', 'name' => '60 Genesis Crystals',
                'desc' => '60 Genesis Crystals Genshin Impact',
                'type' => Product::TYPE_PREPAID, 'base' => 1550000, 'fee' => 100000,
            ],
            [
                'cat' => 'game', 'prov' => 'genshin',
                'sku' => 'GI_WELKIN', 'name' => 'Blessing of the Welkin Moon',
                'desc' => '300 Genesis Crystals + 2700 Primogems',
                'type' => Product::TYPE_PREPAID, 'base' => 7600000, 'fee' => 300000,
            ],
        ];

        foreach ($products as $p) {
            $cat = $cats[$p['cat']];
            $prov = $provs[$p['prov']];

            $product = Product::updateOrCreate(
                ['sku_code' => $p['sku']],
                [
                    'category_id' => $cat->id,
                    'provider_id' => $prov->id,
                    'sku_code' => $p['sku'],
                    'name' => $p['name'],
                    'description' => $p['desc'],
                    'product_type' => $p['type'],
                    'base_price_cents' => $p['base'],
                    'admin_fee_cents' => $p['fee'],
                    'is_active' => true,
                ]
            );

            // Buat route ke MLink
            ProductSupplierRoute::updateOrCreate(
                [
                    'product_id' => $product->id,
                    'provider_id' => $mlink->id,
                ],
                [
                    'priority' => 1,
                    'is_active' => true,
                    'supplier_sku' => $p['sku'],
                    'cost_cents' => $p['base'],
                ]
            );
        }
    }
}

