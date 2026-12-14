<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = \App\Domain\Auth\Models\User::where('phone', '081234567890')->first();
echo "User: " . ($user ? $user->name : 'null') . "\n";
echo "Has PIN: " . ($user && $user->pin_hash ? 'YES' : 'NO') . "\n";
if ($user && $user->pin_hash) {
    echo "Is 123456 valid: " . (\Illuminate\Support\Facades\Hash::check('123456', $user->pin_hash) ? 'YES' : 'NO') . "\n";
}
