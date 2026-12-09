<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

\App\Domain\Ppob\Drivers\MLinkGatewayDriver::enableSimulation(true);

$user = \App\Domain\Auth\Models\User::where('phone', '081234567890')->first();
if (!$user) {
    echo "User 081234567890 not found!\n";
    exit(1);
}

echo "Testing inquiry via service with user {$user->name}...\n";

$product = \App\Domain\Product\Models\Product::with(['provider', 'category'])->where('sku_code', 'PLN20')->first();

/** @var \App\Domain\Inquiry\Services\InquiryService $inquiryService */
$inquiryService = app(\App\Domain\Inquiry\Services\InquiryService::class);

try {
    $inquiry = $inquiryService->inquiry($user, $product, '12000000001');
    echo "Inquiry SUCCESS! ID={$inquiry->id}, Amount={$inquiry->amount_cents->toCents()}, Ref={$inquiry->inquiry_ref}\n";
    echo "Response: " . json_encode($inquiry->provider_response) . "\n";
} catch (\Throwable $e) {
    echo "Inquiry FAILED: " . $e->getMessage() . "\n";
}

echo "\nTesting payment for PLN20...\n";
/** @var \App\Domain\Transaction\Services\TransactionService $txService */
$txService = app(\App\Domain\Transaction\Services\TransactionService::class);
try {
    $tx = $txService->create($user, $product, '12000000001', $inquiry->id ?? null, 2050000);
    echo "Payment SUCCESS! ID={$tx->id}, Status={$tx->status}\n";
} catch (\Throwable $e) {
    echo "Payment FAILED: " . $e->getMessage() . "\n";
}
