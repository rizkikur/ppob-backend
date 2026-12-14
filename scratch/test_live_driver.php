<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$driver = new \App\Domain\Ppob\Drivers\MLinkGatewayDriver();
try {
    echo "Calling inquiry for 12000000001 WITHOUT enableSimulation...\n";
    $res = $driver->inquiry('12000000001', 'PLN20');
    echo "Success: " . json_encode($res) . "\n";
} catch (\Throwable $e) {
    echo "Exception: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
}
