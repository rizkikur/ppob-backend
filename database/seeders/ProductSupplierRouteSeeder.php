<?php

namespace Database\Seeders;

use App\Domain\Ppob\Models\ProductSupplierRoute;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\Provider;
use Illuminate\Database\Seeder;

class ProductSupplierRouteSeeder extends Seeder
{
    public function run(): void
    {
        $mlink = Provider::where('code', 'mlink')->first();
        if (! $mlink) {
            return;
        }

        $skuMap = [
            'TSEL5K' => 'TS5L3',
            'TSEL10K' => 'TS10L3',
            'TSEL20K' => 'TS20L3',
            'TSEL50K' => 'TS50L3',
            'TSEL100K' => 'TS100L3',
            'ISAT10K' => 'IS10L3',
            'ISAT25K' => 'IS25L3',
            'ISAT50K' => 'IS50L3',
            'XL10K' => 'XL10L3',
            'XL25K' => 'XL25L3',
            'XL50K' => 'XL50L3',
            'DATA_TSEL_10GB' => 'TD10GB',
            'DATA_TSEL_25GB' => 'TD25GB',
            'PLN20' => 'PLN20',
            'PLN50' => 'PLN50',
            'PLN100' => 'PLN100',
        ];

        foreach ($skuMap as $systemSku => $supplierSku) {
            $product = Product::where('sku_code', $systemSku)->first();
            if ($product) {
                ProductSupplierRoute::updateOrCreate(
                    [
                        'product_id' => $product->id,
                        'provider_id' => $mlink->id,
                    ],
                    [
                        'priority' => 1,
                        'is_active' => true,
                        'supplier_sku' => $supplierSku,
                        'cost_cents' => $product->base_price_cents?->toCents() ?? 1000000,
                    ]
                );
            }
        }
    }
}

