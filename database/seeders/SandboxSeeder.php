<?php

namespace Database\Seeders;

use App\Domain\Ppob\Drivers\SandboxDriver;
use App\Domain\Product\Models\Operator;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SandboxSeeder extends Seeder
{
    public function run(): void
    {
        if (! SandboxDriver::enabled()) {
            throw new RuntimeException('FillBill Sandbox requires PPOB_SANDBOX_ENABLED in a non-production environment.');
        }

        $providerCodes = SandboxDriver::localRoutingQa()
            ? [SandboxDriver::PROVIDER_CODE, 'mlink']
            : [SandboxDriver::PROVIDER_CODE];
        if (Provider::whereNotIn('code', $providerCodes)->exists()) {
            throw new RuntimeException('Use a separate database for FillBill Sandbox.');
        }

        DB::transaction(function (): void {
            $this->call([UserTierSeeder::class, ProductCategorySeeder::class]);
            ProductCategory::firstOrCreate(
                ['code' => 'emoney'],
                ['name' => 'E-Money', 'sort_order' => 6],
            );
            ProductCategory::firstOrCreate(
                ['code' => 'bpjs'],
                ['name' => 'BPJS Kesehatan', 'sort_order' => 7],
            );
            $supplier = Provider::firstOrCreate(['code' => SandboxDriver::PROVIDER_CODE], [
                'name' => 'Development',
                'driver' => SandboxDriver::class,
                'queue_name' => SandboxDriver::QUEUE,
                'is_active' => true,
                'config' => ['supports_callback' => false, 'supports_check_status' => true],
            ]);
            if ($supplier->name !== 'Development') {
                $supplier->update(['name' => 'Development']);
            }

            foreach (config('ppob.sandbox.products') as $sku => $fixture) {
                $category = ProductCategory::where('code', $fixture['category'])->firstOrFail();
                $operatorCode = $fixture['operator'];
                $prefixRules = in_array($operatorCode, ['TELKOMSEL', 'INDOSAT', 'XL'], true)
                    ? [substr(config('ppob.sandbox.destinations')[$operatorCode]['success'], 0, 4)]
                    : [];
                $operator = Operator::firstOrCreate(['code' => $operatorCode], [
                    'name' => $operatorCode,
                    'category_id' => $category->id,
                    'prefix_rules' => $prefixRules,
                    'is_active' => true,
                ]);

                Product::firstOrCreate(['sku_code' => $sku], [
                    'name' => $fixture['operator'].' '.$category->name.' Uji',
                    'provider_id' => $supplier->id,
                    'operator_id' => $operator->id,
                    'category_id' => $category->id,
                    'product_type' => $fixture['type'],
                    'base_price_cents' => 2000000,
                    'admin_fee_cents' => 150000,
                    'is_active' => true,
                    'allow_failover' => false,
                ]);
            }
        });
    }
}
