<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$driver = new \App\Domain\Ppob\Drivers\MLinkGatewayDriver();
try {
    echo "Calling pay for 12000000001 with PLN20...\n";
    $res = $driver->pay('12000000001', 'PLN20', \App\Domain\Shared\ValueObjects\Money::fromRupiah(20500), 'TRXTEST' . time());
    echo "Pay Result: " . json_encode($res) . "\n";
} catch (\Throwable $e) {
    echo "Exception: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
}
