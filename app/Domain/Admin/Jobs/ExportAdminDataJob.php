<?php

namespace App\Domain\Admin\Jobs;

use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Admin\Models\ApiTrafficLog;
use App\Domain\Admin\Models\TransactionExportJob;
use App\Domain\Admin\Services\AdminApiTrafficService;
use App\Domain\Admin\Services\AdminAuditLogService;
use App\Domain\Admin\Services\AdminFinanceService;
use App\Domain\Admin\Services\AdminProductManagementService;
use App\Domain\Admin\Services\AdminPromoManagementService;
use App\Domain\Admin\Services\AdminReconciliationService;
use App\Domain\Admin\Services\AdminUserManagementService;
use App\Domain\Auth\Models\User;
use App\Domain\Product\Models\Product;
use App\Domain\Promo\Models\Promo;
use App\Domain\Wallet\Models\TopupRequest;
use App\Domain\Wallet\Models\WalletMutation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Unified background CSV export job for Admin V1 & V2 modules.
 *
 * Uses chunk(500) + indexed queries so memory stays constant even for large datasets.
 */
class ExportAdminDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 2;

    public function __construct(
        public TransactionExportJob $exportJob
    ) {}

    public function handle(
        AdminFinanceService $financeService,
        AdminPromoManagementService $promoService,
        AdminReconciliationService $reconciliationService,
        AdminUserManagementService $userService,
        AdminAuditLogService $auditLogService,
        AdminApiTrafficService $trafficService,
        AdminProductManagementService $productService,
    ): void {
        $this->exportJob->update([
            'status' => TransactionExportJob::STATUS_PROCESSING,
        ]);

        $disk = Storage::disk('local');
        $disk->makeDirectory('exports');

        $relativePath = 'exports/'.$this->exportJob->id.'_'.$this->exportJob->filename;
        $fullPath = $disk->path($relativePath);

        $handle = @fopen($fullPath, 'w');
        if (! $handle) {
            $this->exportJob->update([
                'status' => TransactionExportJob::STATUS_FAILED,
                'error_message' => 'Gagal membuat file export di storage server.',
            ]);

            return;
        }

        try {
            // UTF-8 BOM for Excel compatibility
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            [$headers, $query, $rowMapper] = $this->resolveExporter(
                (string) $this->exportJob->export_type,
                $this->exportJob->filters ?? [],
                $financeService,
                $promoService,
                $reconciliationService,
                $userService,
                $auditLogService,
                $trafficService,
                $productService
            );

            fputcsv($handle, $headers);

            $totalRows = (clone $query)->count();
            $this->exportJob->update(['total_rows' => $totalRows]);

            $processed = 0;

            $query->chunk(500, function ($rows) use ($handle, &$processed, $rowMapper): void {
                foreach ($rows as $row) {
                    fputcsv($handle, $rowMapper($row));
                    $processed++;
                }

                $this->exportJob->update(['processed_rows' => $processed]);
            });

            fclose($handle);

            $this->exportJob->update([
                'status' => TransactionExportJob::STATUS_COMPLETED,
                'file_path' => $relativePath,
                'file_size_bytes' => $disk->size($relativePath),
                'processed_rows' => $processed,
                'completed_at' => now(),
                'expires_at' => now()->addHours(24),
            ]);
        } catch (\Throwable $e) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            @unlink($fullPath);

            Log::error('ExportAdminDataJob gagal memproses export', [
                'export_job_id' => $this->exportJob->id,
                'export_type' => $this->exportJob->export_type,
                'error' => $e->getMessage(),
            ]);

            $this->exportJob->update([
                'status' => TransactionExportJob::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{0: array<int, string>, 1: EloquentBuilder|QueryBuilder, 2: \Closure(mixed): array<int, mixed>}
     */
    private function resolveExporter(
        string $type,
        array $filters,
        AdminFinanceService $financeService,
        AdminPromoManagementService $promoService,
        AdminReconciliationService $reconciliationService,
        AdminUserManagementService $userService,
        AdminAuditLogService $auditLogService,
        AdminApiTrafficService $trafficService,
        AdminProductManagementService $productService,
    ): array {
        return match ($type) {
            TransactionExportJob::TYPE_LEDGER => [
                [
                    'ID Mutasi',
                    'Waktu (WIB)',
                    'User ID',
                    'Nama Pengguna',
                    'Email / No HP',
                    'Jenis (Credit/Debit)',
                    'Nominal (Rp)',
                    'Saldo Akhir (Rp)',
                    'Tipe Referensi',
                    'ID Referensi',
                    'Catatan / Alasan',
                ],
                $financeService->buildLedgerQuery($filters),
                fn (WalletMutation $row): array => [
                    $row->id,
                    $row->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                    $row->user_id,
                    $row->user?->name ?? 'System/Deleted',
                    $row->user?->email ?? $row->user?->phone ?? '-',
                    strtoupper((string) $row->type),
                    $row->amount_cents ? $row->amount_cents->toRupiah() : 0,
                    $row->balance_after_cents ? $row->balance_after_cents->toRupiah() : 0,
                    strtoupper((string) $row->reference_type),
                    $row->reference_id ?? '-',
                    $row->description ?? '-',
                ],
            ],
            TransactionExportJob::TYPE_PROMOS => [
                [
                    'Kode Promo',
                    'Nama Kampanye',
                    'Tipe',
                    'Skema Nilai',
                    'Nilai',
                    'Maks Potongan (Rp)',
                    'Min Transaksi (Rp)',
                    'Kuota Terpakai',
                    'Batas Kuota',
                    'Subsidi Terpakai (Rp)',
                    'Plafon Anggaran (Rp)',
                    'Target Kategori',
                    'Target Tier',
                    'Mulai',
                    'Berakhir',
                    'Status',
                ],
                $promoService->buildQuery($filters),
                fn (Promo $promo): array => [
                    $promo->code,
                    $promo->name,
                    $promo->type === Promo::TYPE_DISCOUNT ? 'Diskon Langsung' : 'Cashback Saldo',
                    $promo->value_type === Promo::VALUE_PERCENTAGE ? 'Persentase' : 'Nominal Tetap',
                    $promo->formattedValue(),
                    $promo->max_discount_cents ? (int) round($promo->max_discount_cents->toCents() / 100) : '-',
                    (int) round(($promo->min_transaction_cents?->toCents() ?? 0) / 100),
                    $promo->used_count,
                    $promo->quota ?? 'Tak Terbatas',
                    (int) round(($promo->budget_used_cents?->toCents() ?? 0) / 100),
                    $promo->budget_limit_cents ? (int) round($promo->budget_limit_cents->toCents() / 100) : 'Tak Terbatas',
                    $promo->category?->name ?? 'Semua Kategori',
                    $promo->userTier?->label ?? $promo->userTier?->name ?? 'Semua Tier',
                    $promo->starts_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i') ?? '-',
                    $promo->ends_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i') ?? '-',
                    $promo->computedStatus(),
                ],
            ],
            TransactionExportJob::TYPE_TOPUPS => [
                [
                    'ID Tiket',
                    'Waktu Pengajuan (WIB)',
                    'Nama Pengguna',
                    'No HP / Email',
                    'Metode',
                    'Gateway',
                    'Referensi Gateway',
                    'Nominal (Rp)',
                    'Status',
                    'Waktu Dibayar (WIB)',
                    'Waktu Konfirmasi (WIB)',
                ],
                $financeService->buildTopupQuery($filters),
                fn (TopupRequest $topup): array => [
                    $topup->id,
                    $topup->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                    $topup->user?->name ?? 'User #'.$topup->user_id,
                    $topup->user?->phone ?? $topup->user?->email ?? '-',
                    strtoupper((string) $topup->method),
                    strtoupper((string) ($topup->payment_gateway ?? 'MANUAL')),
                    $topup->gateway_ref ?? '-',
                    $topup->amount_cents ? $topup->amount_cents->toRupiah() : 0,
                    strtoupper((string) $topup->status),
                    $topup->paid_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-',
                    $topup->confirmed_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-',
                ],
            ],
            TransactionExportJob::TYPE_RECONCILIATION => [
                [
                    'ID Selisih',
                    'Tanggal Laporan',
                    'Supplier',
                    'Kode Supplier',
                    'ID Transaksi',
                    'Ref Transaksi',
                    'Ref Supplier',
                    'Tipe Selisih',
                    'Nominal Lokal (Rp)',
                    'Nominal Supplier (Rp)',
                    'Status Lokal',
                    'Status Supplier',
                    'Resolusi',
                    'Catatan Resolusi',
                ],
                $reconciliationService->buildDiscrepanciesQuery($filters),
                fn (object $row): array => [
                    $row->id,
                    $row->report_date ?? '-',
                    $row->provider_name ?? '-',
                    $row->provider_code ?? '-',
                    $row->transaction_id ?? '-',
                    $row->transaction_reference ?? '-',
                    $row->supplier_ref ?? '-',
                    strtoupper((string) ($row->discrepancy_type ?? '-')),
                    (int) round(((int) ($row->local_amount_cents ?? 0)) / 100),
                    (int) round(((int) ($row->supplier_amount_cents ?? 0)) / 100),
                    strtoupper((string) ($row->local_status ?? '-')),
                    strtoupper((string) ($row->supplier_status ?? '-')),
                    strtoupper((string) ($row->resolution ?? '-')),
                    $row->resolution_notes ?? '-',
                ],
            ],
            TransactionExportJob::TYPE_USERS => [
                [
                    'ID User',
                    'Nama',
                    'No HP',
                    'Email',
                    'Tier',
                    'Saldo (Rp)',
                    'Total Transaksi',
                    'Status Akun',
                    'Status KYC',
                    'Terdaftar (WIB)',
                ],
                $userService->buildUsersQuery($filters),
                fn (User $user): array => [
                    $user->id,
                    $user->name,
                    $user->phone ?? '-',
                    $user->email ?? '-',
                    $user->tier?->label ?? $user->tier?->name ?? '-',
                    $user->wallet?->balance_cents ? $user->wallet->balance_cents->toRupiah() : 0,
                    $user->transactions_count ?? 0,
                    $user->is_active ? 'AKTIF' : 'NONAKTIF',
                    $user->is_verified ? 'TERVERIFIKASI' : 'BELUM KYC',
                    $user->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                ],
            ],
            TransactionExportJob::TYPE_AUDIT_LOGS => [
                [
                    'ID Log',
                    'Waktu (WIB)',
                    'Admin',
                    'Aksi',
                    'Target Type',
                    'Target ID',
                    'IP Address',
                    'Alasan / Catatan',
                ],
                $auditLogService->buildQuery($filters),
                fn (AdminAuditLog $log): array => [
                    $log->id,
                    $log->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                    $log->admin?->name ?? 'System',
                    $log->action,
                    $log->target_type ?? '-',
                    $log->target_id ?? '-',
                    $log->ip_address ?? '-',
                    $log->reason ?? '-',
                ],
            ],
            TransactionExportJob::TYPE_TRAFFIC => [
                [
                    'ID Log',
                    'Waktu (WIB)',
                    'Request ID',
                    'Tipe Klien',
                    'Nama Klien',
                    'Method',
                    'Endpoint',
                    'HTTP Status',
                    'Latensi (ms)',
                    'IP Address',
                ],
                $trafficService->buildLogsQuery($filters),
                fn (ApiTrafficLog $log): array => [
                    $log->id,
                    $log->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                    $log->request_id ?? '-',
                    $log->client_type ?? '-',
                    $log->client_name ?? '-',
                    $log->method,
                    $log->endpoint,
                    $log->http_status,
                    $log->response_time_ms ?? 0,
                    $log->ip_address ?? '-',
                ],
            ],
            TransactionExportJob::TYPE_PRODUCTS => [
                [
                    'Kode SKU',
                    'Nama Produk',
                    'Kategori',
                    'Operator',
                    'Provider',
                    'Tipe Produk',
                    'Harga Modal (Rp)',
                    'Biaya Admin (Rp)',
                    'Status',
                ],
                $productService->buildProductsQuery($filters),
                fn (Product $product): array => [
                    $product->sku_code,
                    $product->name,
                    $product->category?->name ?? '-',
                    $product->operator?->name ?? '-',
                    $product->provider?->name ?? '-',
                    strtoupper((string) ($product->product_type ?? 'prepaid')),
                    $product->base_price_cents ? $product->base_price_cents->toRupiah() : 0,
                    $product->admin_fee_cents ? $product->admin_fee_cents->toRupiah() : 0,
                    $product->is_active ? 'AKTIF' : 'NONAKTIF',
                ],
            ],
            default => throw new \InvalidArgumentException("Tipe export [{$type}] tidak didukung."),
        };
    }
}
