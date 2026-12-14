<?php

namespace App\Domain\Ppob\Drivers;

use App\Domain\Ppob\Contracts\PpobProviderInterface;
use App\Domain\Ppob\Services\SupplierLoggerService;
use App\Domain\Product\Models\Provider;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Shared\Http\ApiResponse;
use App\Domain\Shared\Services\ReferenceGenerator;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Transaction\Jobs\CheckTransactionStatusJob;
use App\Domain\Transaction\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Driver M-Link Gateway (H2H-JSON V.1.0).
 *
 * Mengimplementasikan koneksi HTTP POST JSON dengan signature HMAC-SHA256,
 * pengambilan katalog produk (ProductInquiry), cek saldo (Balance), cek status (CekStatus),
 * serta transaksi Pulsa, Paket Data, E-Wallet, dan PLN Prepaid/Postpaid.
 */
class MLinkGatewayDriver implements PpobProviderInterface
{
    public const DEV_ENDPOINT = 'https://api.m-link.id:7771/json';

    private static ?array $mockInquiryResult = null;

    private static ?array $mockPayResult = null;

    private static ?array $mockCheckStatusResult = null;

    private static ?array $mockPricelistResult = null;

    private static ?array $mockBalanceResult = null;

    private static bool $simulationMode = false;

    public static function setMockInquiry(?array $result): void
    {
        self::$mockInquiryResult = $result;
    }

    public static function setMockPay(?array $result): void
    {
        self::$mockPayResult = $result;
    }

    public static function setMockCheckStatus(?array $result): void
    {
        self::$mockCheckStatusResult = $result;
    }

    public static function setMockPricelist(?array $result): void
    {
        self::$mockPricelistResult = $result;
    }

    public static function setMockBalance(?array $result): void
    {
        self::$mockBalanceResult = $result;
    }

    public static function enableSimulation(bool $enabled = true): void
    {
        self::$simulationMode = $enabled;
    }

    /**
     * Generate signature sesuai spesifikasi M-Link Gateway:
     * Base64 Encoded of HMAC_SHA256(secret-key, client_id:req_id:password).
     */
    public function generateSignature(string $clientId, string $reqId, string $password, string $secretKey): string
    {
        $payload = $clientId.':'.$reqId.':'.$password;
        $hash = hash_hmac('sha256', $payload, $secretKey, true);

        return base64_encode($hash);
    }

    /**
     * Dapatkan konfigurasi Provider M-Link (dari model Provider di DB atau fallback ke config/env).
     *
     * @return array{client_id: string, password: string, secret_key: string, api_url: string, webhook_secret: string}
     */
    public function resolveConfig(?Provider $provider = null): array
    {
        if ($provider === null) {
            try {
                $provider = Provider::where('code', 'mlink')->first();
            } catch (\Throwable) {
                $provider = null;
            }
        }
        $dbConfig = $provider?->config ?? [];
        $webhookSecret = (string) ($dbConfig['webhook_secret'] ?? '');
        if (trim($webhookSecret) === '' || $webhookSecret === 'mlink_secret_key') {
            $webhookSecret = (string) config('ppob.providers.mlink.webhook_secret', '');
        }

        $rawUrl = (string) ($dbConfig['base_url'] ?? $dbConfig['api_url'] ?? config('ppob.providers.mlink.api_url', 'https://gateway.m-link.id/json'));
        $port = ! empty($dbConfig['port']) ? (int) $dbConfig['port'] : null;

        // Otomatis gabungkan port & path /json jika terpisah
        if (! empty($rawUrl)) {
            $parsed = parse_url($rawUrl);
            if (isset($parsed['host'])) {
                $scheme = $parsed['scheme'] ?? 'http';
                $host = $parsed['host'];
                $effectivePort = $parsed['port'] ?? $port;
                $path = $parsed['path'] ?? '/json';
                if ($path === '' || $path === '/') {
                    $path = '/json';
                }

                $portStr = $effectivePort ? ":{$effectivePort}" : '';
                $rawUrl = "{$scheme}://{$host}{$portStr}{$path}";
            }
        }

        return [
            'client_id' => (string) ($dbConfig['username'] ?? $dbConfig['client_id'] ?? config('ppob.providers.mlink.client_id', 'xymetri')),
            'password' => (string) ($dbConfig['password'] ?? config('ppob.providers.mlink.password', 'provided-by-admin')),
            'secret_key' => (string) ($dbConfig['secret_key'] ?? $dbConfig['api_key'] ?? config('ppob.providers.mlink.secret_key', 'provided-by-admin')),
            'api_url' => $rawUrl,
            'ca_bundle' => (string) ($dbConfig['ca_bundle'] ?? config('ppob.providers.mlink.ca_bundle', '')),
            'webhook_secret' => $webhookSecret,
        ];
    }

    /**
     * Pastikan req_id unik dan panjangnya tidak melebihi batas 20 karakter dari M-Link Gateway.
     */
    public function ensureValidReqId(?string $reqId = null): string
    {
        return ReferenceGenerator::ensureValid($reqId, 'ML');
    }

    /**
     * Kirim request ke M-Link Gateway endpoint JSON.
     */
    public function sendRequest(string $action, array $body = [], ?string $reqId = null, ?Provider $provider = null, ?int $transactionId = null): array
    {
        if (! SandboxDriver::allows(self::class)) {
            throw BusinessException::providerUnavailable('M-Link');
        }

        $config = $this->resolveConfig($provider);
        if (SandboxDriver::localRoutingQa() && $config['api_url'] !== self::DEV_ENDPOINT) {
            throw BusinessException::providerUnavailable('M-Link Dev');
        }

        $reqId = $this->ensureValidReqId($reqId);
        $reqDate = Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s');

        $signature = $this->generateSignature(
            $config['client_id'],
            $reqId,
            $config['password'],
            $config['secret_key']
        );

        $payload = [
            'header' => [
                'action' => $action,
                'client_id' => $config['client_id'],
                'req_id' => $reqId,
                'req_date' => $reqDate,
                'signature' => $signature,
            ],
            'body' => (object) $body,
        ];

        // Jalankan simulasi jika offline / testing / simulation mode aktif
        if (app()->environment('local', 'testing') && (self::$simulationMode || empty($config['api_url']) || str_contains($config['api_url'], 'example.com'))) {
            $simStart = microtime(true);
            $simResult = $this->simulateResponse($action, $body, $reqId);
            $simDuration = (int) max(1, round((microtime(true) - $simStart) * 1000));
            SupplierLoggerService::logOutbound(
                'mlink',
                $action.' (simulasi)',
                $config['api_url'] ?: 'Simulasi lokal',
                $payload,
                $simResult,
                200,
                $simDuration,
                $reqId,
                $transactionId
            );

            return $simResult;
        }

        if (parse_url($config['api_url'], PHP_URL_SCHEME) !== 'https') {
            return ['body' => ['rc' => '003', 'message' => 'Endpoint supplier harus menggunakan HTTPS']];
        }

        Log::info('MLink Gateway HTTP Request', [
            'action' => $action,
            'url' => $config['api_url'],
            'client_id' => $config['client_id'],
            'req_id' => $reqId,
        ]);

        $requestStart = microtime(true);
        try {
            $request = Http::connectTimeout(5)
                ->timeout(25)
                ->withoutRedirecting()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ]);
            if ($config['ca_bundle'] !== '') {
                $request->withOptions(['verify' => $config['ca_bundle']]);
            }

            $response = $request->post($config['api_url'], $payload);

            $durationMs = (int) max(1, round((microtime(true) - $requestStart) * 1000));

            Log::info('MLink Gateway HTTP Response', [
                'action' => $action,
                'status' => $response->status(),
            ]);

            $responseBody = $response->json() ?? [];

            SupplierLoggerService::logOutbound(
                'mlink',
                $action,
                $config['api_url'],
                $payload,
                $responseBody ?: $response->body(),
                $response->status(),
                $durationMs,
                $reqId,
                $transactionId
            );

            if (! $response->successful()) {
                Log::warning('MLink Gateway HTTP error', [
                    'action' => $action,
                    'status' => $response->status(),
                ]);

                return [
                    'header' => ['req_id' => $reqId, 'ref_id' => ''],
                    'body' => [
                        'status' => 'FAILED',
                        'rc' => '003',
                        'description' => 'Internal Processing Timeout',
                        'message' => 'HTTP request failed: '.$response->status(),
                    ],
                ];
            }

            return $response->json() ?? [];
        } catch (\Throwable $e) {
            Log::error('MLink Gateway exception', ['action' => $action, 'error' => $e->getMessage()]);

            SupplierLoggerService::logOutbound(
                'mlink',
                $action,
                $config['api_url'],
                $payload,
                null,
                null,
                (int) round((microtime(true) - $requestStart) * 1000),
                $reqId,
                $transactionId
            );

            if ($action === 'ProductInquiry') {
                if (! $e instanceof ConnectionException) {
                    throw BusinessException::providerError('M-Link', 'permintaan katalog gagal diproses');
                }

                throw new BusinessException(
                    'PROVIDER_UNAVAILABLE',
                    'Katalog M-Link gagal dimuat karena koneksi ke gateway gagal. Coba lagi setelah koneksi tersedia.',
                    503
                );
            }

            return [
                'header' => ['req_id' => $reqId, 'ref_id' => ''],
                'body' => [
                    'status' => 'FAILED',
                    'rc' => '003',
                    'description' => 'Internal Processing Timeout',
                    'message' => $e->getMessage(),
                ],
            ];
        }
    }

    /**
     * Ambil seluruh katalog produk dari upstream M-Link Gateway (ProductInquiry).
     *
     * @return array<int, array{supplier_sku: string, name: string, category_name: string, cost_cents: int, status: string, raw_data: array}>
     */
    public function getPricelist(Provider $provider): array
    {
        if (self::$mockPricelistResult !== null) {
            return self::$mockPricelistResult;
        }

        $res = $this->sendRequest('ProductInquiry', [], null, $provider);
        $body = $res['body'] ?? [];
        $rc = (string) ($body['rc'] ?? '');
        $products = $body['data']['product'] ?? null;
        if (($rc !== '' && $rc !== '000') || strtoupper((string) ($body['status'] ?? '')) === 'FAILED') {
            throw BusinessException::providerError('M-Link', 'permintaan katalog ditolak atau gagal diproses');
        }

        if (! is_array($products)) {
            throw BusinessException::providerError('M-Link', 'respons katalog tidak valid');
        }

        $items = [];
        foreach ($products as $p) {
            $unitPrice = (float) ($p['unit_price'] ?? 0);
            $items[] = [
                'supplier_sku' => (string) ($p['product_id'] ?? ''),
                'name' => (string) ($p['description'] ?? $p['product_id'] ?? ''),
                'category_name' => (string) ($p['operator'] ?? 'General'),
                'cost_cents' => (int) round($unitPrice * 100), // Rupiah ke Cents
                'status' => strtoupper((string) ($p['status'] ?? '')) === 'OPEN' ? 'active' : 'maintenance',
                'raw_data' => $p,
            ];
        }

        return $items;
    }

    /**
     * Cek sisa saldo deposit di M-Link Gateway (Balance).
     *
     * @return array{success: bool, balance_cents: int, balance_formatted: string, message: string, raw: array}
     */
    public function checkBalance(Provider $provider): array
    {
        if (self::$mockBalanceResult !== null) {
            return self::$mockBalanceResult;
        }

        $res = $this->sendRequest('Balance', [], null, $provider);
        $body = $res['body'] ?? [];
        $balanceRp = (int) ($body['balance'] ?? 0);
        $balanceCents = $balanceRp * 100;

        return [
            'success' => ($body['rc'] ?? '') === '000' || ($body['status'] ?? '') === 'SUCCESS',
            'balance_cents' => $balanceCents,
            'balance_formatted' => 'Rp '.number_format($balanceRp, 0, ',', '.'),
            'message' => (string) ($body['message'] ?? 'Saldo deposit M-Link Gateway.'),
            'raw' => $res,
        ];
    }

    public function supportsLiveBalance(Provider $provider): bool
    {
        $config = $this->resolveConfig($provider);
        $host = parse_url($config['api_url'] ?? '', PHP_URL_HOST);

        return ! self::$simulationMode && self::$mockBalanceResult === null
            && is_string($host) && $host !== ''
            && ! str_contains($host, 'example.com');
    }

    /**
     * Inquiry tagihan / akun (E-Wallet & PLN).
     */
    public function inquiry(string $customerNumber, string $productCode, ?Provider $provider = null): array
    {
        if (self::$mockInquiryResult !== null) {
            return self::$mockInquiryResult;
        }

        $codeUpper = strtoupper($productCode);

        // A. Inquiry PLN Prepaid / Pascabayar
        if (str_starts_with($codeUpper, 'PLN')) {
            $res = $this->sendRequest('PLNPrepaidQuery', [
                'product_id' => $productCode,
                'cust_id' => $customerNumber,
            ], provider: $provider);

            $body = $res['body'] ?? [];
            $rc = $body['rc'] ?? '000';
            if ($rc !== '000' && ($body['status'] ?? '') !== 'SUCCESS') {
                throw new BusinessException(
                    'INQUIRY_FAILED',
                    $this->formatInquiryErrorMessage($body, 'Nomor tidak ditemukan')
                );
            }

            $unitPrice = (float) ($body['unit_price'] ?? 0);
            $nama = $body['data']['nama'] ?? $customerNumber;

            return [
                'ref' => (string) ($res['header']['ref_id'] ?? $customerNumber),
                'amount_cents' => (int) round($unitPrice * 100),
                'customer_name' => (string) $nama,
                'raw' => $body,
            ];
        }

        // B. Inquiry Akun E-Wallet (eWalletQuery)
        if ($this->isEwalletCode($codeUpper)) {
            $res = $this->sendRequest('eWalletQuery', [
                'product_id' => $productCode,
                'cust_id' => $customerNumber,
            ], provider: $provider);

            $body = $res['body'] ?? [];
            $rc = (string) ($body['rc'] ?? '');
            $name = $body['data']['name'] ?? $body['data']['nama'] ?? null;
            $succeeded = $rc === '000' || ($rc === '' && strtoupper($body['status'] ?? '') === 'SUCCESS');
            if (! $succeeded || ! is_string($name) || trim($name) === '') {
                throw new BusinessException(
                    'INQUIRY_FAILED',
                    $this->formatInquiryErrorMessage($body, 'Nomor tidak ditemukan')
                );
            }

            $unitPrice = (float) ($body['unit_price'] ?? 0);

            return [
                'ref' => (string) ($res['header']['ref_id'] ?? $customerNumber),
                'amount_cents' => (int) round($unitPrice * 100),
                'customer_name' => trim($name),
                'raw' => $body,
            ];
        }

        // C. Produk Pulsa / Paket Data murni prabayar
        throw BusinessException::productTypeMismatch('postpaid', 'prepaid');
    }

    private function formatInquiryErrorMessage(array $body, string $fallback): string
    {
        $raw = trim((string) ($body['message'] ?? $body['description'] ?? $fallback));
        $cleaned = preg_replace('/^Gagal\s*[-:]\s*/i', '', $raw) ?? $raw;
        $cleaned = trim($cleaned);
        if ($cleaned === '') {
            $cleaned = $fallback;
        }
        if (! str_ends_with($cleaned, '.')) {
            $cleaned .= '.';
        }

        return "Inquiry gagal : {$cleaned}";
    }

    private function isEwalletCode(string $sku): bool
    {
        foreach (['DNA', 'DANA', 'GPC', 'GOPAY', 'OVO', 'SPAY', 'LINKAJA'] as $prefix) {
            if (str_starts_with($sku, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Eksekusi transaksi pembayaran / topup ke M-Link Gateway.
     */
    public function pay(string $customerNumber, string $productCode, Money $amount, string $transactionRef, ?Provider $provider = null): array
    {
        if (self::$mockPayResult !== null) {
            return self::$mockPayResult;
        }

        $codeUpper = strtoupper($productCode);
        $body = [
            'product_id' => $productCode,
            'cust_id' => $customerNumber,
        ];

        // Tentukan action sesuai kategori produk
        if (str_starts_with($codeUpper, 'PLN')) {
            $action = 'PLNPrepaidTopup';
        } elseif ($this->isEwalletCode($codeUpper)) {
            $action = 'eWalletPayment';
            // Dukungan open-denom jika amount bernilai khusus
            if ($amount->toCents() > 0) {
                $body['amount'] = (string) round($amount->toRupiah());
            }
        } else {
            // Pulsa, Paket Data, dsb
            $action = 'TopupRequest';
        }

        $res = $this->sendRequest(
            $action,
            $body,
            $transactionRef,
            $provider,
            transactionId: ctype_digit($transactionRef) ? (int) $transactionRef : null
        );

        return $this->formatTransactionResponse($res, $transactionRef);
    }

    /**
     * Cek status transaksi ke M-Link Gateway via action CekStatus.
     */
    public function checkStatus(string $providerRef, ?Provider $provider = null): array
    {
        if (self::$mockCheckStatusResult !== null) {
            return self::$mockCheckStatusResult;
        }

        $res = $this->sendRequest('CekStatus', [
            'order_req_id' => $providerRef,
        ], provider: $provider);

        return $this->formatTransactionResponse($res, $providerRef);
    }

    /**
     * Format respon standar internal dari payload M-Link Gateway.
     *
     * @return array{status: 'success'|'pending'|'failed', provider_ref: string, rc: ?string, code: ?string, message: string, raw: array}
     */
    private function formatTransactionResponse(array $res, string $fallbackRef): array
    {
        $header = $res['header'] ?? [];
        $body = $res['body'] ?? [];

        $rawRc = (string) ($body['rc'] ?? '');
        $statusStr = strtoupper((string) ($body['status'] ?? ''));
        $refId = (string) ($header['ref_id'] ?? $fallbackRef);

        // Standarisasi Status
        if (in_array($rawRc, ['003', '011', '030'], true) || in_array($statusStr, ['PENDING', 'PROCESSING'], true)) {
            $status = 'pending';
        } elseif ($rawRc === '000' || ($rawRc === '' && $statusStr === 'SUCCESS')) {
            $status = 'success';
        } elseif ($rawRc !== '' && in_array($statusStr, ['FAILED', 'FAILURE', 'CANCELLED'], true)) {
            $status = 'failed';
        } else {
            $status = 'pending';
        }

        $sn = (string) ($body['serial_no'] ?? ($body['data']['token'] ?? ($body['token'] ?? ($body['sn'] ?? ''))));
        if ($sn === '' && isset($body['message']) && is_string($body['message']) && preg_match('/SN\s*=\s*([A-Za-z0-9\-]+)/i', $body['message'], $m)) {
            $sn = $m[1];
        }
        $message = (string) ($body['message'] ?? $body['description'] ?? 'Respon gateway supplier');

        return [
            'status' => $status,
            'provider_ref' => $refId ?: $fallbackRef,
            'serial_number' => $sn,
            'rc' => $rawRc,
            'code' => $rawRc,
            'message' => $message,
            'raw' => [
                'rc' => $rawRc,
                'status' => $statusStr,
                'serial_number' => $sn,
                'serial_no' => $sn,
                'token' => $body['data']['token'] ?? $sn,
                'unit_price' => $body['unit_price'] ?? null,
                'balance' => $body['balance'] ?? null,
                'ref_id' => $refId,
                'data' => $body['data'] ?? [],
                'description' => $body['description'] ?? null,
                'message' => $message,
            ],
        ];
    }

    /**
     * Verifikasi signature webhook dari M-Link Gateway.
     */
    public function verifyWebhookSignature(string $rawBody, string $signature, ?Provider $provider = null): bool
    {
        $secret = $this->resolveConfig($provider)['webhook_secret'];
        if (trim($secret) === '' || $secret === 'mlink_secret_key' || $rawBody === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        $cleanSignature = str_starts_with($signature, 'sha256=')
            ? substr($signature, 7)
            : $signature;

        return hash_equals($expected, $cleanSignature);
    }

    /**
     * Custom Webhook Callback Handler untuk endpoint /api/callback/mlink.
     */
    public function handleWebhook(Request $request, Provider $provider): JsonResponse
    {
        $payload = $request->all();
        $reqId = data_get($payload, 'header.req_id') ?? ($payload['req_id'] ?? null);
        if ((! is_string($reqId) && ! is_int($reqId)) || trim((string) $reqId) === '' || strlen((string) $reqId) > 100) {
            return ApiResponse::error('WEBHOOK_PAYLOAD_INVALID', 'req_id wajib diisi dan harus valid', 422);
        }

        $reqId = (string) $reqId;
        $matches = Transaction::query()
            ->where(function (Builder $query) use ($provider): void {
                $query->where('supplier_id', $provider->id)
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull('supplier_id')
                        ->whereHas('product', fn (Builder $product) => $product->where('provider_id', $provider->id)));
            })
            ->where(function (Builder $query) use ($reqId): void {
                $query->where('idempotency_key', $reqId)->orWhere('provider_ref', $reqId);
                if (ctype_digit($reqId) && (string) (int) $reqId === $reqId) {
                    $query->orWhereKey((int) $reqId);
                }
            })
            ->limit(2)
            ->get();

        $tx = $matches->count() === 1 ? $matches->first() : null;
        $response = ApiResponse::success([
            'message' => 'Callback M-Link Gateway diterima',
            'req_id' => $reqId,
        ]);

        if ($tx && Cache::add('ppob:mlink:callback:'.$tx->id, true, 30)) {
            SupplierLoggerService::logCallback(
                $provider->code,
                '/'.$request->path(),
                $payload,
                $response->getStatusCode(),
                $reqId,
                $tx->id,
                $response->getData(true)
            );

            if ($tx->status === Transaction::STATUS_PROCESSING) {
                CheckTransactionStatusJob::dispatch($tx, $reqId)->afterCommit();
            }
        }

        return $response;
    }

    /**
     * Generator simulasi pengujian berdasarkan dokumen resmi QA M-Link Gateway.
     */
    private function simulateResponse(string $action, array $body, string $reqId): array
    {
        $refId = 'REF'.time().rand(100, 999);
        $productId = (string) ($body['product_id'] ?? '');
        $custId = (string) ($body['cust_id'] ?? '');

        // 1. ProductInquiry
        if ($action === 'ProductInquiry') {
            return [
                'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                'body' => [
                    'product_id' => '',
                    'cust_id' => '',
                    'status' => 'SUCCESS',
                    'rc' => '000',
                    'description' => 'Transaction Success',
                    'message' => 'Please see data field',
                    'unit_price' => '0',
                    'balance_used' => '0',
                    'balance' => '6740781',
                    'serial_no' => '',
                    'data' => [
                        'product' => [
                            [
                                'operator' => 'DANA',
                                'product_id' => 'DNA10',
                                'denom' => '10000',
                                'description' => 'Saldo Dana 10rb',
                                'unit_price' => '10000',
                                'status' => 'OPEN',
                            ],
                            [
                                'operator' => 'Telkomsel',
                                'product_id' => 'TS10L3',
                                'denom' => '10000',
                                'description' => 'Telkomsel 10K L3',
                                'unit_price' => '10100',
                                'status' => 'OPEN',
                            ],
                            [
                                'operator' => 'PLN',
                                'product_id' => 'PLN20',
                                'denom' => '20000',
                                'description' => 'PLN Token 20K',
                                'unit_price' => '20500',
                                'status' => 'OPEN',
                            ],
                        ],
                    ],
                ],
            ];
        }

        // 2. Balance
        if ($action === 'Balance') {
            return [
                'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                'body' => [
                    'product_id' => '',
                    'cust_id' => '',
                    'status' => 'SUCCESS',
                    'rc' => '000',
                    'description' => 'Success',
                    'message' => 'Your balance: 500.001',
                    'unit_price' => '0',
                    'balance_used' => '0',
                    'balance' => '500001',
                    'serial_no' => '',
                    'data' => [],
                ],
            ];
        }

        // 3. CekStatus
        if ($action === 'CekStatus') {
            $orderReqId = (string) ($body['order_req_id'] ?? '');

            return [
                'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                'body' => [
                    'product_id' => $productId,
                    'cust_id' => $custId,
                    'status' => 'SUCCESS',
                    'rc' => '000',
                    'description' => 'Transaction Success',
                    'message' => 'Status checked successfully',
                    'serial_no' => 'SN-MLINK-STATUS-'.time(),
                    'unit_price' => '10100',
                    'balance_used' => '10100',
                    'balance' => '489901',
                    'data' => [],
                ],
            ];
        }

        // 4. Skenario Unit Test QA M-Link:
        // A. Pulsa & Paket Data GSM (TS10L3, TS5L3, TSEL, ISAT, XL, DATA)
        if ($productId === 'TS10L3' || $productId === 'TS5L3' || str_starts_with($productId, 'TS') || str_starts_with($productId, 'TSEL') || str_starts_with($productId, 'TD') || str_starts_with($productId, 'IS') || str_starts_with($productId, 'XL') || str_starts_with($productId, 'DATA')) {
            return match ($custId) {
                '081380312001' => [
                    'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                    'body' => [
                        'product_id' => $productId,
                        'cust_id' => $custId,
                        'status' => 'FAILED',
                        'rc' => '007',
                        'description' => 'Nomor pelanggan tidak ditemukan / salah',
                        'message' => 'Gagal - Nomor salah',
                        'serial_no' => '',
                    ],
                ],
                '081380312002' => [
                    'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                    'body' => [
                        'product_id' => $productId,
                        'cust_id' => $custId,
                        'status' => 'FAILED',
                        'rc' => '006',
                        'description' => 'Gangguan koneksi biller',
                        'message' => 'Gagal - Gangguan Biller',
                        'serial_no' => '',
                    ],
                ],
                '081380312003' => [
                    'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                    'body' => [
                        'product_id' => $productId,
                        'cust_id' => $custId,
                        'status' => 'PENDING',
                        'rc' => '030',
                        'description' => 'Transaksi Pending',
                        'message' => 'Pending upstream processing',
                        'serial_no' => '',
                    ],
                ],
                default => [
                    'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                    'body' => [
                        'product_id' => $productId,
                        'cust_id' => $custId,
                        'status' => 'SUCCESS',
                        'rc' => '000',
                        'description' => 'Transaction Success',
                        'message' => "TRX {$productId} KE {$custId} , SUKSES. SAL=489901,HRG=10100,SN=0041000180894618",
                        'unit_price' => '10100',
                        'balance_used' => '10100',
                        'balance' => '489901',
                        'serial_no' => '0041000180894618',
                        'data' => [],
                    ],
                ],
            };
        }

        // B. PLN Prepaid Query & Topup
        if (str_starts_with(strtoupper($productId), 'PLN')) {
            if ($action === 'PLNPrepaidQuery') {
                return match ($custId) {
                    '12000000000' => [
                        'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                        'body' => [
                            'status' => 'FAILED',
                            'rc' => '007',
                            'description' => 'Nomor pelanggan tidak ditemukan / salah',
                            'message' => 'Gagal - Nomor tidak ditemukan',
                        ],
                    ],
                    '12000000003' => [
                        'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                        'body' => [
                            'status' => 'FAILED',
                            'rc' => '003',
                            'description' => 'Internal Processing Timeout',
                            'message' => 'Gagal - Timeout',
                        ],
                    ],
                    '12000000004' => [
                        'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                        'body' => [
                            'status' => 'FAILED',
                            'rc' => '006',
                            'description' => 'Gangguan koneksi biller',
                            'message' => 'Gagal - Gangguan Biller',
                        ],
                    ],
                    default => [
                        'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                        'body' => [
                            'product_id' => $productId,
                            'cust_id' => $custId,
                            'status' => 'SUCCESS',
                            'rc' => '000',
                            'description' => 'Transaction Success',
                            'message' => "meter={$custId};nama=MAHAYANA GARBILEKA 01;daya=R1 /2200 VA;id_pel=550000000001",
                            'unit_price' => '21000',
                            'data' => [
                                'no_meter' => $custId,
                                'id_pel' => '550000000001',
                                'nama' => 'MAHAYANA GARBILEKA 01',
                                'daya' => 'R1 /2200 VA',
                            ],
                        ],
                    ],
                };
            }

            // PLN Prepaid Topup
            return match ($custId) {
                '12000000002' => [
                    'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                    'body' => [
                        'status' => 'PENDING',
                        'rc' => '030',
                        'description' => 'Transaksi Pending',
                        'message' => 'Pending - Sukses via Callback',
                    ],
                ],
                '12000000005' => [
                    'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                    'body' => [
                        'status' => 'FAILED',
                        'rc' => '006',
                        'description' => 'Gangguan koneksi biller',
                        'message' => 'Gagal transaksi PLN',
                    ],
                ],
                default => [
                    'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                    'body' => [
                        'product_id' => $productId,
                        'cust_id' => $custId,
                        'status' => 'SUCCESS',
                        'rc' => '000',
                        'description' => 'Transaction Success',
                        'serial_no' => '3797-4760-0161-1083-4669',
                        'unit_price' => '21000',
                        'balance_used' => '21000',
                        'balance' => '347356',
                        'message' => 'TRX PLN BERHASIL. SN=3797-4760-0161-1083-4669',
                        'data' => [
                            'token' => '3797-4760-0161-1083-4669',
                            'kwh' => '13,4',
                            'nama' => 'MAHAYANA GARBILEKA 01',
                            'daya' => 'R1 /2200 VA',
                        ],
                    ],
                ],
            };
        }

        // C. E-Wallet
        if ($this->isEwalletCode(strtoupper($productId)) &&
            in_array($action, ['eWalletQuery', 'eWalletPayment'], true)) {
            if ($action === 'eWalletQuery') {
                return [
                    'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                    'body' => [
                        'product_id' => $productId,
                        'cust_id' => $custId,
                        'status' => 'SUCCESS',
                        'rc' => '000',
                        'description' => 'Transaction Success',
                        'data' => [
                            'cust_id' => $custId,
                            'name' => 'GOPAY NAMA AKUN 000',
                        ],
                    ],
                ];
            }

            // eWalletPayment
            if ($custId === '081380312001') {
                return [
                    'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                    'body' => [
                        'status' => 'FAILED',
                        'rc' => '007',
                        'description' => 'Nomor pelanggan tidak ditemukan / salah',
                        'message' => 'FAILED',
                    ],
                ];
            }

            if ($custId === '081380312003') {
                return [
                    'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                    'body' => [
                        'status' => 'PENDING',
                        'rc' => '030',
                        'description' => 'Transaksi Pending',
                        'message' => 'PENDING - FAILED ±5 detik',
                    ],
                ];
            }

            return [
                'header' => ['req_id' => $reqId, 'ref_id' => $refId],
                'body' => [
                    'product_id' => $productId,
                    'cust_id' => $custId,
                    'status' => 'SUCCESS',
                    'rc' => '000',
                    'description' => 'Transaction Success',
                    'serial_no' => '210531GM11365635/GOPAY NAMA AKUN 000',
                    'unit_price' => '21000',
                    'balance_used' => '21000',
                    'balance' => '428301',
                    'message' => 'TRX EWALLET BERHASIL',
                    'data' => [],
                ],
            ];
        }

        // Default Success fallback
        return [
            'header' => ['req_id' => $reqId, 'ref_id' => $refId],
            'body' => [
                'product_id' => $productId,
                'cust_id' => $custId,
                'status' => 'SUCCESS',
                'rc' => '000',
                'description' => 'Transaction Success',
                'serial_no' => 'SN-MLINK-'.time(),
                'unit_price' => '10000',
                'balance_used' => '10000',
                'balance' => '500000',
                'data' => [],
            ],
        ];
    }
}
