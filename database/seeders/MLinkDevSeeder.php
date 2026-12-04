<?php

namespace Database\Seeders;

use App\Domain\Product\Models\Operator;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MLinkDevSeeder extends Seeder
{
    public function run(): void
    {
        $url = parse_url((string) config('ppob.providers.mlink.api_url')) ?: [];
        if (! app()->environment('local', 'testing', 'staging') || config('ppob.sandbox.enabled')
            || ($url['scheme'] ?? null) !== 'https'
            || ($url['host'] ?? null) !== 'api.m-link.id'
            || ($url['port'] ?? null) !== 7771
            || ($url['path'] ?? null) !== '/json') {
            throw new RuntimeException('M-Link Dev requires the dedicated HTTPS development endpoint with sandbox mode disabled.');
        }

        if (Provider::where('code', '!=', 'mlink')->exists() || Product::whereNotIn('sku_code', ['TSEL5K', 'TSEL10K'])->exists()) {
            throw new RuntimeException('Use a separate database for the M-Link Dev catalog.');
        }

        if (blank(config('ppob.providers.mlink.password')) || blank(config('ppob.providers.mlink.secret_key'))) {
            throw new RuntimeException('Configure the M-Link Dev credentials before seeding.');
        }

        DB::transaction(function (): void {
            $this->call([UserTierSeeder::class, ProductCategorySeeder::class, OperatorSeeder::class, MLinkProviderSeeder::class]);

            $provider = Provider::where('code', 'mlink')->firstOrFail();
            $provider->update([
                'name' => 'M-Link Dev',
                'config' => array_replace($provider->config, config('ppob.providers.mlink')),
            ]);
            $category = ProductCategory::where('code', 'pulsa')->firstOrFail();
            $operator = Operator::where('code', 'TELKOMSEL')->firstOrFail();

            foreach ([
                'TSEL5K' => ['Telkomsel Pulsa 5.000', 510000, 40000],
                'TSEL10K' => ['Telkomsel Pulsa 10.000', 1010000, 65000],
            ] as $sku => [$name, $cost, $fee]) {
                Product::updateOrCreate(['sku_code' => $sku], [
                    'name' => $name,
                    'provider_id' => $provider->id,
                    'category_id' => $category->id,
                    'operator_id' => $operator->id,
                    'product_type' => Product::TYPE_PREPAID,
                    'base_price_cents' => $cost,
                    'admin_fee_cents' => $fee,
                    'is_active' => true,
                    'allow_failover' => false,
                ]);
            }

            $this->call(ProductSupplierRouteSeeder::class);
        });
    }
}
