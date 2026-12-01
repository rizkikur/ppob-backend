<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (config('ppob.sandbox.enabled')) {
            $this->call(SandboxSeeder::class);

            return;
        }

        $this->call([
            UserTierSeeder::class,
            ProductCategorySeeder::class,
            OperatorSeeder::class,
        ]);

        if (! app()->environment('local', 'testing')) {
            return;
        }

        $this->call([
            ProviderSeeder::class,
            MLinkProviderSeeder::class,
            ProductSeeder::class,
            ProductTierPriceSeeder::class,
            UserDemoSeeder::class,
            PartnerDemoSeeder::class,
            TransactionDemoSeeder::class,
        ]);
    }
}
