<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';

$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

$request = \Illuminate\Http\Request::create('/api/v1/inquiry', 'OPTIONS');
$request->headers->set('Origin', 'http://localhost:50000');
$request->headers->set('Access-Control-Request-Method', 'POST');
$request->headers->set('Access-Control-Request-Headers', 'authorization,content-type,idempotency-key,x-pin-token');

$response = $kernel->handle($request);
echo "OPTIONS /api/v1/inquiry Status: " . $response->getStatusCode() . "\n";
echo "Access-Control-Allow-Origin: " . $response->headers->get('Access-Control-Allow-Origin') . "\n";
echo "Access-Control-Allow-Headers: " . $response->headers->get('Access-Control-Allow-Headers') . "\n";

$requestTx = \Illuminate\Http\Request::create('/api/v1/transactions', 'OPTIONS');
$requestTx->headers->set('Origin', 'http://localhost:50000');
$requestTx->headers->set('Access-Control-Request-Method', 'POST');
$requestTx->headers->set('Access-Control-Request-Headers', 'authorization,content-type,idempotency-key,x-pin-token');

$responseTx = $kernel->handle($requestTx);
echo "OPTIONS /api/v1/transactions Status: " . $responseTx->getStatusCode() . "\n";
echo "Access-Control-Allow-Origin: " . $responseTx->headers->get('Access-Control-Allow-Origin') . "\n";
