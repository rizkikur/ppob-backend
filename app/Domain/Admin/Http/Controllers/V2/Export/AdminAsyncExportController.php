<?php

namespace App\Domain\Admin\Http\Controllers\V2\Export;

use App\Domain\Admin\Jobs\ExportAdminDataJob;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\TransactionExportJob;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unified async CSV export controller for Admin V1 & V2 modules.
 */
class AdminAsyncExportController extends Controller
{
    private const TYPE_CONFIG = [
        TransactionExportJob::TYPE_LEDGER => [
            'prefix' => 'ledger-mutations',
            'gate' => 'access-finance',
        ],
        TransactionExportJob::TYPE_PROMOS => [
            'prefix' => 'laporan-promo-cashback',
            'gate' => null,
        ],
        TransactionExportJob::TYPE_TOPUPS => [
            'prefix' => 'topup-requests',
            'gate' => 'access-finance',
        ],
        TransactionExportJob::TYPE_RECONCILIATION => [
            'prefix' => 'rekonsiliasi-settlement',
            'gate' => 'access-finance',
        ],
        TransactionExportJob::TYPE_USERS => [
            'prefix' => 'pengguna-mobile',
            'gate' => null,
        ],
        TransactionExportJob::TYPE_AUDIT_LOGS => [
            'prefix' => 'audit-logs',
            'gate' => 'view-audit-logs',
        ],
        TransactionExportJob::TYPE_TRAFFIC => [
            'prefix' => 'api-traffic-logs',
            'gate' => 'view-traffic-monitoring',
        ],
        TransactionExportJob::TYPE_PRODUCTS => [
            'prefix' => 'katalog-produk-ppob',
            'gate' => null,
        ],
    ];

    public function store(Request $request, string $type): JsonResponse
    {
        $config = $this->resolveConfig($type);
        $this->authorizeType($request, $config['gate']);

        $filters = $this->validateFilters($request, $type);
        $filename = $config['prefix'].'-'.now()->format('Ymd-His').'.csv';

        $exportJob = TransactionExportJob::create([
            'admin_id' => $request->user('admin')->id,
            'export_type' => $type,
            'filename' => $filename,
            'filters' => $filters,
            'status' => TransactionExportJob::STATUS_PENDING,
        ]);

        ExportAdminDataJob::dispatch($exportJob);

        $isV2 = $request->routeIs('admin.v2.*');

        return response()->json([
            'success' => true,
            'message' => 'Proses export CSV berhasil dijadwalkan di latar belakang.',
            'job' => $this->serializeJob($exportJob, $isV2),
        ], 202);
    }

    public function status(Request $request, TransactionExportJob $job): JsonResponse
    {
        $this->authorizeJobAccess($request, $job);

        return response()->json([
            'success' => true,
            'job' => $this->serializeJob($job, $request->routeIs('admin.v2.*')),
        ]);
    }

    public function download(Request $request, TransactionExportJob $job): StreamedResponse
    {
        $this->authorizeJobAccess($request, $job);

        if (! $job->isCompleted() || ! $job->file_path) {
            abort(404, 'File export belum selesai diproses.');
        }

        if ($job->isExpired()) {
            abort(410, 'File export telah kedaluwarsa.');
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($job->file_path)) {
            abort(404, 'File fisik export tidak ditemukan di server.');
        }

        return $disk->download(
            $job->file_path,
            $job->filename,
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    public function recent(Request $request, string $type): JsonResponse
    {
        $config = $this->resolveConfig($type);
        $this->authorizeType($request, $config['gate']);

        $isV2 = $request->routeIs('admin.v2.*');
        $jobs = TransactionExportJob::query()
            ->where('admin_id', $request->user('admin')->id)
            ->where('export_type', $type)
            ->latest('id')
            ->take(5)
            ->get()
            ->map(fn (TransactionExportJob $j) => $this->serializeJob($j, $isV2));

        return response()->json([
            'success' => true,
            'jobs' => $jobs,
        ]);
    }

    /**
     * @return array{prefix: string, gate: ?string}
     */
    private function resolveConfig(string $type): array
    {
        if (! isset(self::TYPE_CONFIG[$type])) {
            abort(404, 'Jenis export tidak ditemukan.');
        }

        return self::TYPE_CONFIG[$type];
    }

    private function authorizeType(Request $request, ?string $gate): void
    {
        /** @var Admin|null $admin */
        $admin = $request->user('admin');
        if (! $admin) {
            abort(401, 'Autentikasi admin diperlukan.');
        }

        if ($gate !== null && ! $admin->can($gate)) {
            abort(403, 'Anda tidak memiliki akses untuk export modul ini.');
        }
    }

    private function authorizeJobAccess(Request $request, TransactionExportJob $job): void
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');
        if ($job->admin_id !== $admin->id && ! $admin->isSuperAdmin()) {
            abort(403, 'Anda tidak memiliki hak untuk mengakses export ini.');
        }

        $gate = self::TYPE_CONFIG[$job->export_type]['gate'] ?? null;
        if ($gate !== null && ! $admin->can($gate)) {
            abort(403, 'Anda tidak memiliki akses untuk modul ini.');
        }
    }

    private function validateFilters(Request $request, string $type): array
    {
        return match ($type) {
            TransactionExportJob::TYPE_LEDGER => $request->validate([
                'type' => ['nullable', Rule::in(['credit', 'debit'])],
                'reference_type' => ['nullable', Rule::in(['topup', 'transaction', 'refund', 'adjustment', 'cashback'])],
                'search' => ['nullable', 'string', 'max:100'],
                'start_date' => ['nullable', 'date_format:Y-m-d'],
                'end_date' => ['nullable', 'date_format:Y-m-d'],
            ]),
            TransactionExportJob::TYPE_PROMOS => $request->validate([
                'q' => ['nullable', 'string', 'max:100'],
                'type' => ['nullable', Rule::in(['discount', 'cashback'])],
                'status' => ['nullable', Rule::in(['active', 'scheduled', 'expired', 'inactive'])],
                'category_id' => ['nullable', 'integer', 'min:1'],
            ]),
            TransactionExportJob::TYPE_TOPUPS => $request->validate([
                'status' => ['nullable', Rule::in(['pending', 'paid', 'failed', 'rejected', 'expired'])],
                'search' => ['nullable', 'string', 'max:100'],
                'start_date' => ['nullable', 'date_format:Y-m-d'],
                'end_date' => ['nullable', 'date_format:Y-m-d'],
            ]),
            TransactionExportJob::TYPE_RECONCILIATION => $request->validate([
                'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
                'report_date' => ['nullable', 'date_format:Y-m-d'],
                'resolution' => ['nullable', Rule::in(['unresolved', 'resolved_manual', 'resolved_auto', 'ignored'])],
                'search' => ['nullable', 'string', 'max:100'],
            ]),
            TransactionExportJob::TYPE_USERS => $request->validate([
                'search' => ['nullable', 'string', 'max:100'],
                'user_tier_id' => ['nullable', 'integer', 'exists:user_tiers,id'],
                'is_active' => ['nullable'],
                'is_verified' => ['nullable'],
            ]),
            TransactionExportJob::TYPE_AUDIT_LOGS => $request->validate([
                'search' => ['nullable', 'string', 'max:100'],
                'admin_id' => ['nullable', 'integer', 'exists:admins,id'],
                'action' => ['nullable', 'string', 'max:100'],
                'target_type' => ['nullable', 'string', 'max:100'],
                'date_from' => ['nullable', 'date_format:Y-m-d'],
                'date_to' => ['nullable', 'date_format:Y-m-d'],
            ]),
            TransactionExportJob::TYPE_TRAFFIC => $request->validate([
                'search' => ['nullable', 'string', 'max:100'],
                'status_category' => ['nullable', Rule::in(['2xx', '4xx', '5xx'])],
                'http_status' => ['nullable', 'integer'],
                'method' => ['nullable', 'string', 'max:10'],
                'client_type' => ['nullable', 'string', 'max:30'],
                'from_date' => ['nullable', 'date_format:Y-m-d'],
                'to_date' => ['nullable', 'date_format:Y-m-d'],
            ]),
            TransactionExportJob::TYPE_PRODUCTS => $request->validate([
                'q' => ['nullable', 'string', 'max:100'],
                'category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
                'operator_id' => ['nullable', 'integer', 'exists:operators,id'],
                'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
                'is_active' => ['nullable'],
                'product_type' => ['nullable', 'string', 'max:30'],
            ]),
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeJob(TransactionExportJob $job, bool $isV2): array
    {
        $statusRoute = $isV2 ? 'admin.v2.exports.status' : 'admin.exports.status';
        $downloadRoute = $isV2 ? 'admin.v2.exports.download' : 'admin.exports.download';

        return [
            'id' => $job->id,
            'export_type' => $job->export_type ?? TransactionExportJob::TYPE_TRANSACTIONS,
            'filename' => $job->filename,
            'status' => $job->status,
            'total_rows' => $job->total_rows,
            'processed_rows' => $job->processed_rows,
            'progress_pct' => $job->getProgressPercentage(),
            'formatted_size' => $job->formatted_file_size,
            'error_message' => $job->error_message,
            'is_completed' => $job->isCompleted(),
            'is_failed' => $job->isFailed(),
            'status_url' => route($statusRoute, $job),
            'download_url' => $job->isCompleted() ? route($downloadRoute, $job) : null,
            'created_at' => $job->created_at?->diffForHumans(),
        ];
    }
}
