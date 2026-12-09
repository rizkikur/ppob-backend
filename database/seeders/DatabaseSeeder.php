<?php

namespace Database\Seeders;

use App\Domain\Ppob\Drivers\SandboxDriver;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (SandboxDriver::localRoutingQa()) {
            DB::transaction(fn () => $this->call([MLinkDevSeeder::class, SandboxSeeder::class]));

            return;
        }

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
