<?php

namespace Database\Seeders;

use App\Domain\Ppob\Drivers\MLinkGatewayDriver;
use App\Domain\Ppob\Drivers\SandboxDriver;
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
        if (! app()->environment('local', 'testing', 'staging') || config('ppob.sandbox.enabled')
            || config('ppob.providers.mlink.api_url') !== MLinkGatewayDriver::DEV_ENDPOINT) {
            throw new RuntimeException('M-Link Dev requires the dedicated HTTPS development endpoint with sandbox mode disabled.');
        }

        $providerCodes = ['mlink'];
        $skuCodes = ['TSEL5K', 'TSEL10K', 'PLN20', 'DNAPOPEN'];
        if (SandboxDriver::localRoutingQa()) {
            $providerCodes[] = SandboxDriver::PROVIDER_CODE;
            $skuCodes = array_merge($skuCodes, array_keys(config('ppob.sandbox.products')));
        }

        if (Provider::whereNotIn('code', $providerCodes)->exists() || Product::whereNotIn('sku_code', $skuCodes)->exists()) {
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
