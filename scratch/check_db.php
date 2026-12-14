<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo "--- DATABASE STATUS ---\n";
echo "Products count: " . \App\Domain\Product\Models\Product::count() . "\n";
$pln = \App\Domain\Product\Models\Product::where('sku_code', 'PLN20')->first();
if ($pln) {
    echo "PLN20 found: ID={$pln->id}, type={$pln->product_type}, active={$pln->is_active}, provider_id={$pln->provider_id}\n";
} else {
    echo "PLN20 NOT FOUND!\n";
}

$mlink = \App\Domain\Product\Models\Provider::where('code', 'mlink')->first();
if ($mlink) {
    echo "Provider mlink found: ID={$mlink->id}, driver={$mlink->driver}, active={$mlink->is_active}\n";
} else {
    echo "Provider mlink NOT FOUND!\n";
}

echo "Routes count: " . \App\Domain\Ppob\Models\ProductSupplierRoute::count() . "\n";
$route = \App\Domain\Ppob\Models\ProductSupplierRoute::where('supplier_sku', 'PLN20')->first();
if ($route) {
    echo "Route PLN20 found: product_id={$route->product_id}, provider_id={$route->provider_id}, active={$route->is_active}\n";
} else {
    echo "Route PLN20 NOT FOUND!\n";
}

$users = \App\Domain\Auth\Models\User::count();
echo "Users count: {$users}\n";
