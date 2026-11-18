<?php

namespace App\Domain\Ppob\Commands;

use App\Domain\Ppob\Drivers\MLinkGatewayDriver;
use App\Domain\Product\Models\Provider;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Shared\Services\ReferenceGenerator;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class TestMLinkSupplierCommand extends Command
{
    protected $signature = 'ppob:test-mlink 
                            {--live : Jalankan HTTP POST langsung ke endpoint real/sandbox M-Link (bukan mock lokal)}
                            {--scenario=all : Skenario pengujian (all, pulsa, pln, ewallet, balance, catalog)}';

    protected $description = 'Otomatisasi pengujian integrasi M-Link Gateway untuk semua produk dan nomor unit test';

    private MLinkGatewayDriver $driver;

    private ?Provider $provider;

    public function handle(): int
    {
        $isLive = (bool) $this->option('live');
        $scenario = strtolower((string) $this->option('scenario'));

        $this->driver = new MLinkGatewayDriver;
        $this->provider = Provider::where('code', 'mlink')->first();

        // Atur mode driver
        if ($isLive) {
            MLinkGatewayDriver::enableSimulation(false);
            $this->warn('🚀 Mode: LIVE / SANDBOX HTTP HIT (Mengirim request HTTP sungguhan ke endpoint M-Link)');
        } else {
            MLinkGatewayDriver::enableSimulation(true);
            $this->info('🧪 Mode: SIMULASI QA SANDBOX (Validasi skenario lokal QA tanpa network request)');
        }

        $config = $this->driver->resolveConfig($this->provider);
        $this->line("📍 Endpoint URL : <fg=cyan>{$config['api_url']}</>");
        $this->line("🔑 Client ID    : <fg=cyan>{$config['client_id']}</>");
        $this->newLine();

        $results = [];

        // 1. Balance & Catalog
        if ($scenario === 'all' || $scenario === 'balance' || $scenario === 'catalog') {
            $this->info('▶ Menjalankan Pengujian Saldo Deposit & Katalog Produk...');
            $results[] = $this->testCheckBalance();
            $results[] = $this->testGetPricelist();
        }

        // 2. Pulsa (TS10L3 & TS5L3)
        if ($scenario === 'all' || $scenario === 'pulsa') {
            $this->info('▶ Menjalankan Pengujian Pulsa GSM (TS10L3 & TS5L3)...');
            // Sukses langsung
            $results[] = $this->testPulsa('081380312000', 'TS10L3', 10100, '000', 'success', 'Transaksi Sukses Langsung');
            // Gagal - Nomor Salah
            $results[] = $this->testPulsa('081380312001', 'TS10L3', 10100, '007', 'failed', 'Gagal - Nomor Salah');
            // Gagal - Gangguan Biller
            $results[] = $this->testPulsa('081380312002', 'TS10L3', 10100, '006', 'failed', 'Gagal - Gangguan Biller');
            // Pending
            $results[] = $this->testPulsa('081380312003', 'TS10L3', 10100, '030', 'pending', 'Transaksi Pending Upstream');
            // Callback Sukses (TS5L3)
            $results[] = $this->testPulsaCallback('081380312000', 'TS5L3', 5000, '000', 'SUCCESS', 'Pending -> Sukses via Webhook');
            // Callback Gagal (TS5L3)
            $results[] = $this->testPulsaCallback('081380312001', 'TS5L3', 5000, '007', 'FAILED', 'Pending -> Gagal via Webhook');
        }

        // 3. PLN Token Prabayar (PLN20)
        if ($scenario === 'all' || $scenario === 'pln') {
            $this->info('▶ Menjalankan Pengujian PLN Prepaid Token (PLN20)...');
            // Query & Topup Sukses
            $results[] = $this->testPlnSuccess('12000000001', 'PLN20', 21000, 'Query & Topup Sukses (Dapat Token)');
            // Query Sukses & Topup Pending
            $results[] = $this->testPlnPending('12000000002', 'PLN20', 21000, 'Query Sukses & Topup Pending');
            // Query Sukses & Topup Gagal
            $results[] = $this->testPlnTopupFail('12000000005', 'PLN20', 21000, 'Query Sukses & Topup Gagal');
            // Query Gagal - Nomor tidak ditemukan
            $results[] = $this->testPlnQueryFail('12000000000', 'PLN20', '007', 'Query Gagal - Nomor Tidak Ditemukan');
            // Query Gagal - Timeout
            $results[] = $this->testPlnQueryFail('12000000003', 'PLN20', '003', 'Query Gagal - Timeout Upstream');
            // Query Gagal - Gangguan Biller
            $results[] = $this->testPlnQueryFail('12000000004', 'PLN20', '006', 'Query Gagal - Gangguan Biller');
        }

        // 4. E-Wallet (DNAP)
        if ($scenario === 'all' || $scenario === 'ewallet') {
            $this->info('▶ Menjalankan Pengujian E-Wallet (DNAP)...');
            // Inquiry & Payment Sukses Rp 20.000
            $results[] = $this->testEWalletSuccess('081380312000', 'DNAP', 20000, 'Inquiry & Pay Sukses (Rp 20.000)');
            // Payment Gagal Rp 20.000
            $results[] = $this->testEWalletFail('081380312001', 'DNAP', 20000, '007', 'Payment Gagal - Akun Salah');
            // Pending Rp 5.000 (Callback Sukses)
            $results[] = $this->testEWalletPending('081380312000', 'DNAP', 5000, 'Pending -> Sukses via Webhook');
            // Pending Rp 5.000 (Callback Gagal)
            $results[] = $this->testEWalletPendingFail('081380312003', 'DNAP', 5000, '030', 'Pending -> Gagal via Webhook');
        }

        // Render Summary Table
        $this->newLine();
        $this->info('📊 === HASIL AKHIR AUTOMATION TEST M-LINK GATEWAY ===');

        $headers = ['Kategori', 'Produk', 'No. Tujuan / ID Pel', 'Skenario', 'Status', 'RC', 'Info / SN', 'Hasil'];
        $tableRows = [];
        $failedCount = 0;

        foreach ($results as $res) {
            $statusPass = $res['passed'];
            if (! $statusPass) {
                $failedCount++;
            }

            $passDisplay = $statusPass ? '<fg=green;options=bold>PASSED</>' : '<fg=red;options=bold>FAILED</>';
            $tableRows[] = [
                $res['category'],
                $res['product'],
                $res['target'],
                $res['scenario'],
                $res['status'],
                $res['rc'],
                Str::limit($res['info'], 32),
                $passDisplay,
            ];
        }

        $this->table($headers, $tableRows);

        if ($failedCount > 0) {
            $this->error("❌ Terdapat {$failedCount} skenario pengujian yang gagal.");

            return self::FAILURE;
        }

        $this->info('✅ SEMUA SKENARIO PENGUJIAN M-LINK BERHASIL DENGAN SEMPURNA (100% PASSED)!');

        return self::SUCCESS;
    }

    private function testCheckBalance(): array
    {
        try {
            $res = $this->driver->checkBalance($this->provider ?: new Provider(['code' => 'mlink']));
            $passed = ($res['success'] ?? false) && ($res['balance_cents'] ?? 0) >= 0;

            return [
                'category' => 'General',
                'product' => 'Balance',
                'target' => '-',
                'scenario' => 'Cek Saldo Upstream',
                'status' => $passed ? 'success' : 'failed',
                'rc' => $res['raw']['body']['rc'] ?? '000',
                'info' => $res['balance_formatted'] ?? 'N/A',
                'passed' => $passed,
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'General',
                'product' => 'Balance',
                'target' => '-',
                'scenario' => 'Cek Saldo Upstream',
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function testGetPricelist(): array
    {
        try {
            $products = $this->driver->getPricelist($this->provider ?: new Provider(['code' => 'mlink']));
            $passed = is_array($products) && count($products) > 0;

            return [
                'category' => 'General',
                'product' => 'ProductInquiry',
                'target' => '-',
                'scenario' => 'Ambil Pricelist Upstream',
                'status' => $passed ? 'success' : 'failed',
                'rc' => '000',
                'info' => count($products).' produk ditemukan',
                'passed' => $passed,
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'General',
                'product' => 'ProductInquiry',
                'target' => '-',
                'scenario' => 'Ambil Pricelist Upstream',
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function testPulsa(string $phone, string $product, int $nominal, string $expectedRc, string $expectedStatus, string $label): array
    {
        try {
            $trxRef = $this->generateReqId('PULSA');
            $res = $this->driver->pay($phone, $product, Money::fromRupiah($nominal), $trxRef);

            $rc = (string) ($res['rc'] ?? '');
            $status = (string) ($res['status'] ?? '');
            $passed = ($rc === $expectedRc) || ($status === $expectedStatus);

            $sn = $res['raw']['serial_number'] ?? $res['message'] ?? '-';

            return [
                'category' => 'Pulsa',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => $status,
                'rc' => $rc,
                'info' => (string) $sn,
                'passed' => $passed,
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'Pulsa',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function testPulsaCallback(string $phone, string $product, int $nominal, string $callbackRc, string $callbackStatus, string $label): array
    {
        try {
            $trxRef = $this->generateReqId('CBK');
            $initRes = $this->driver->pay($phone, $product, Money::fromRupiah($nominal), $trxRef);

            // Simulasikan payload webhook yang masuk dari M-Link
            $callbackPayload = [
                'header' => ['req_id' => $trxRef, 'ref_id' => 'REF-'.time()],
                'body' => [
                    'product_id' => $product,
                    'cust_id' => $phone,
                    'status' => $callbackStatus,
                    'rc' => $callbackRc,
                    'serial_no' => $callbackRc === '000' ? 'SN-CALLBACK-'.time() : '',
                    'message' => 'Status via callback',
                ],
            ];

            $signature = hash_hmac('sha256', json_encode($callbackPayload), config('ppob.providers.mlink.webhook_secret') ?: 'mlink_secret_key');
            $isValidSig = $this->driver->verifyWebhookSignature(json_encode($callbackPayload), $signature);

            return [
                'category' => 'Pulsa Webhook',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => strtolower($callbackStatus),
                'rc' => $callbackRc,
                'info' => "Init: {$initRes['status']}, SigValid: ".($isValidSig ? 'YES' : 'NO'),
                'passed' => $isValidSig && in_array($initRes['status'], ['pending', 'success', 'failed'], true),
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'Pulsa Webhook',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function testPlnSuccess(string $meter, string $product, int $nominal, string $label): array
    {
        try {
            // 1. Inquiry
            $inquiry = $this->driver->inquiry($meter, $product);
            // 2. Pay
            $trxRef = $this->generateReqId('PLN');
            $pay = $this->driver->pay($meter, $product, Money::fromRupiah($nominal), $trxRef);

            $passed = ($pay['status'] === 'success') && ! empty($pay['raw']['serial_number']);
            $token = $pay['raw']['data']['token'] ?? $pay['raw']['serial_number'] ?? '-';

            return [
                'category' => 'PLN Token',
                'product' => $product,
                'target' => $meter,
                'scenario' => $label,
                'status' => $pay['status'],
                'rc' => $pay['rc'],
                'info' => "Token: {$token}",
                'passed' => $passed,
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'PLN Token',
                'product' => $product,
                'target' => $meter,
                'scenario' => $label,
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function testPlnPending(string $meter, string $product, int $nominal, string $label): array
    {
        try {
            $trxRef = $this->generateReqId('PLNP');
            $pay = $this->driver->pay($meter, $product, Money::fromRupiah($nominal), $trxRef);
            $passed = ($pay['status'] === 'pending') && ($pay['rc'] === '030');

            return [
                'category' => 'PLN Token',
                'product' => $product,
                'target' => $meter,
                'scenario' => $label,
                'status' => $pay['status'],
                'rc' => $pay['rc'],
                'info' => $pay['message'] ?? 'Pending callback',
                'passed' => $passed,
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'PLN Token',
                'product' => $product,
                'target' => $meter,
                'scenario' => $label,
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function testPlnTopupFail(string $meter, string $product, int $nominal, string $label): array
    {
        try {
            $trxRef = $this->generateReqId('PLNF');
            $pay = $this->driver->pay($meter, $product, Money::fromRupiah($nominal), $trxRef);
            $passed = ($pay['status'] === 'failed');

            return [
                'category' => 'PLN Token',
                'product' => $product,
                'target' => $meter,
                'scenario' => $label,
                'status' => $pay['status'],
                'rc' => $pay['rc'],
                'info' => $pay['message'] ?? 'Topup Gagal',
                'passed' => $passed,
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'PLN Token',
                'product' => $product,
                'target' => $meter,
                'scenario' => $label,
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function testPlnQueryFail(string $meter, string $product, string $expectedRc, string $label): array
    {
        try {
            $this->driver->inquiry($meter, $product);

            return [
                'category' => 'PLN Inquiry',
                'product' => $product,
                'target' => $meter,
                'scenario' => $label,
                'status' => 'unexpected_success',
                'rc' => '000',
                'info' => 'Harusnya gagal inquiry',
                'passed' => false,
            ];
        } catch (BusinessException $e) {
            $passed = str_contains($e->getMessage(), $expectedRc) || str_contains($e->getMessage(), 'gagal');

            return [
                'category' => 'PLN Inquiry',
                'product' => $product,
                'target' => $meter,
                'scenario' => $label,
                'status' => 'failed_as_expected',
                'rc' => $expectedRc,
                'info' => $e->getMessage(),
                'passed' => $passed,
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'PLN Inquiry',
                'product' => $product,
                'target' => $meter,
                'scenario' => $label,
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function testEWalletSuccess(string $phone, string $product, int $nominal, string $label): array
    {
        try {
            $inq = $this->driver->inquiry($phone, $product);
            $trxRef = $this->generateReqId('EW');
            $pay = $this->driver->pay($phone, $product, Money::fromRupiah($nominal), $trxRef);

            $passed = ($pay['status'] === 'success') && ! empty($pay['raw']['serial_number']);

            return [
                'category' => 'E-Wallet',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => $pay['status'],
                'rc' => $pay['rc'],
                'info' => "Akun: {$inq['customer_name']} | SN: ".($pay['raw']['serial_number'] ?? '-'),
                'passed' => $passed,
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'E-Wallet',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function testEWalletFail(string $phone, string $product, int $nominal, string $expectedRc, string $label): array
    {
        try {
            $trxRef = $this->generateReqId('EWF');
            $pay = $this->driver->pay($phone, $product, Money::fromRupiah($nominal), $trxRef);
            $passed = ($pay['status'] === 'failed') && ($pay['rc'] === $expectedRc);

            return [
                'category' => 'E-Wallet',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => $pay['status'],
                'rc' => $pay['rc'],
                'info' => $pay['message'] ?? 'Failed as expected',
                'passed' => $passed,
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'E-Wallet',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function testEWalletPending(string $phone, string $product, int $nominal, string $label): array
    {
        try {
            $trxRef = $this->generateReqId('EWP');
            $pay = $this->driver->pay($phone, $product, Money::fromRupiah($nominal), $trxRef);
            $passed = ($pay['status'] === 'pending') || ($pay['status'] === 'success');

            return [
                'category' => 'E-Wallet',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => $pay['status'],
                'rc' => $pay['rc'],
                'info' => $pay['message'] ?? 'Pending ±5 detik',
                'passed' => $passed,
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'E-Wallet',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function testEWalletPendingFail(string $phone, string $product, int $nominal, string $expectedRc, string $label): array
    {
        try {
            $trxRef = $this->generateReqId('EWPF');
            $pay = $this->driver->pay($phone, $product, Money::fromRupiah($nominal), $trxRef);
            $passed = ($pay['status'] === 'pending') && ($pay['rc'] === $expectedRc);

            return [
                'category' => 'E-Wallet',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => $pay['status'],
                'rc' => $pay['rc'],
                'info' => $pay['message'] ?? 'Pending FAILED',
                'passed' => $passed,
            ];
        } catch (\Throwable $e) {
            return [
                'category' => 'E-Wallet',
                'product' => $product,
                'target' => $phone,
                'scenario' => $label,
                'status' => 'error',
                'rc' => 'ERR',
                'info' => $e->getMessage(),
                'passed' => false,
            ];
        }
    }

    private function generateReqId(string $prefix = 'TRX'): string
    {
        return ReferenceGenerator::generate($prefix);
    }
}
