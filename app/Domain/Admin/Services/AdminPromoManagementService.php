<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\Admin;
use App\Domain\Promo\Models\Promo;
use App\Domain\Promo\Models\PromoUsage;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminPromoManagementService
{
    public function __construct(
        protected AdminAuditLogService $auditLogService
    ) {}

    public function buildQuery(array $filters): Builder
    {
        $now = now();

        return Promo::query()
            ->with(['category:id,name', 'userTier:id,name,label'])
            ->when(! empty($filters['q']), function (Builder $q) use ($filters) {
                $term = trim((string) $filters['q']);
                $q->where(function (Builder $sub) use ($term) {
                    $sub->where('code', 'like', "%{$term}%")
                        ->orWhere('name', 'like', "%{$term}%");
                });
            })
            ->when(! empty($filters['type']), fn (Builder $q) => $q->where('type', $filters['type']))
            ->when(! empty($filters['category_id']), fn (Builder $q) => $q->where('target_category_id', $filters['category_id']))
            ->when(! empty($filters['status']), function (Builder $q) use ($filters, $now) {
                match ($filters['status']) {
                    'active' => $q->currentlyValid(),
                    'scheduled' => $q->where('is_active', true)->where('starts_at', '>', $now),
                    'expired' => $q->where('is_active', true)->where('ends_at', '<', $now),
                    'inactive' => $q->where('is_active', false),
                    default => null,
                };
            })
            ->orderByDesc('is_active')
            ->orderByDesc('id');
    }

    public function filterPromos(array $filters, int $perPage = 10): Paginator
    {
        return $this->buildQuery($filters)
            ->simplePaginate($perPage)
            ->withQueryString();
    }

    public function getKpiSummary(): array
    {
        $activePromos = Promo::query()->currentlyValid()->get(['id', 'type', 'budget_limit_cents', 'budget_used_cents']);
        $activeCount = $activePromos->count();
        $activeDiscountCount = $activePromos->where('type', Promo::TYPE_DISCOUNT)->count();
        $activeCashbackCount = $activePromos->where('type', Promo::TYPE_CASHBACK)->count();

        $totalUsedCount = (int) PromoUsage::query()
            ->where('status', '!=', PromoUsage::STATUS_RELEASED)
            ->count();
        $discountUsedCount = (int) PromoUsage::query()
            ->where('status', '!=', PromoUsage::STATUS_RELEASED)
            ->where('promo_type', Promo::TYPE_DISCOUNT)
            ->count();
        $cashbackUsedCount = (int) PromoUsage::query()
            ->where('status', '!=', PromoUsage::STATUS_RELEASED)
            ->where('promo_type', Promo::TYPE_CASHBACK)
            ->count();

        $totalBudgetUsedCents = (int) Promo::query()->sum('budget_used_cents');
        $totalBudgetLimitCents = (int) Promo::query()->whereNotNull('budget_limit_cents')->sum('budget_limit_cents');
        $activeBudgetLimitCents = (int) $activePromos->sum(fn ($p) => $p->budget_limit_cents?->toCents() ?? 0);
        $activeBudgetUsedCents = (int) $activePromos->sum(fn ($p) => $p->budget_used_cents?->toCents() ?? 0);

        $remainingBudgetCents = max(0, $activeBudgetLimitCents - $activeBudgetUsedCents);
        $utilizationPct = $activeBudgetLimitCents > 0
            ? min(100.0, round(($activeBudgetUsedCents / $activeBudgetLimitCents) * 100, 1))
            : 0.0;

        return [
            'active_count' => $activeCount,
            'active_discount_count' => $activeDiscountCount,
            'active_cashback_count' => $activeCashbackCount,
            'total_campaigns' => Promo::query()->count(),
            'total_used_count' => $totalUsedCount,
            'discount_used_count' => $discountUsedCount,
            'cashback_used_count' => $cashbackUsedCount,
            'total_budget_used_cents' => $totalBudgetUsedCents,
            'total_budget_limit_cents' => $totalBudgetLimitCents,
            'active_budget_limit_cents' => $activeBudgetLimitCents,
            'remaining_budget_cents' => $remainingBudgetCents,
            'budget_utilization_pct' => $utilizationPct,
        ];
    }

    public function createPromo(array $data, Admin $admin): Promo
    {
        return DB::transaction(function () use ($data, $admin): Promo {
            $payload = $this->normalizePayload($data);
            $payload['created_by'] = $admin->id;
            $payload['updated_by'] = $admin->id;

            $promo = Promo::create($payload);

            $this->auditLogService->log(
                $admin,
                'promo.created',
                $promo,
                ['new' => $promo->toArray()],
            );

            return $promo;
        });
    }

    public function updatePromo(Promo $promo, array $data, Admin $admin): Promo
    {
        return DB::transaction(function () use ($promo, $data, $admin): Promo {
            $oldValues = $promo->toArray();
            $payload = $this->normalizePayload($data);
            $payload['updated_by'] = $admin->id;

            $promo->update($payload);

            $this->auditLogService->log(
                $admin,
                'promo.updated',
                $promo,
                ['old' => $oldValues, 'new' => $promo->fresh()->toArray()],
            );

            return $promo->fresh();
        });
    }

    public function toggleStatus(Promo $promo, Admin $admin, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($promo, $admin, $reason): bool {
            $oldStatus = $promo->is_active;
            $newStatus = ! $oldStatus;

            $promo->update([
                'is_active' => $newStatus,
                'updated_by' => $admin->id,
            ]);

            $this->auditLogService->log(
                $admin,
                $newStatus ? 'promo.activated' : 'promo.deactivated',
                $promo,
                ['old' => ['is_active' => $oldStatus], 'new' => ['is_active' => $newStatus]],
                $reason,
            );

            return $newStatus;
        });
    }

    public function exportPromosCsv(array $filters): StreamedResponse
    {
        $filename = 'laporan-promo-cashback-'.now()->format('Ymd-His').'.csv';
        $query = $this->buildQuery($filters);

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($handle, [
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
            ]);

            $query->chunk(200, function ($promos) use ($handle) {
                /** @var Promo $promo */
                foreach ($promos as $promo) {
                    fputcsv($handle, [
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
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Konversi input Rupiah / Persen dari form Admin menjadi cents / basis points.
     */
    private function normalizePayload(array $data): array
    {
        $valueType = $data['value_type'];
        $rawValue = (float) $data['value'];
        $storedValue = $valueType === Promo::VALUE_PERCENTAGE
            ? (int) round($rawValue * 100) // % -> basis points (10% = 1000)
            : (int) round($rawValue * 100); // Rp -> cents (Rp 5.000 = 500000)

        $maxDiscountRupiah = $data['max_discount_rupiah'] ?? null;
        $minTrxRupiah = (float) ($data['min_transaction_rupiah'] ?? 0);
        $budgetLimitRupiah = $data['budget_limit_rupiah'] ?? null;

        return [
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'description' => $data['description'] ?? null,
            'type' => $data['type'],
            'value_type' => $valueType,
            'value' => $storedValue,
            'max_discount_cents' => ($maxDiscountRupiah !== null && $maxDiscountRupiah !== '') ? (int) round((float) $maxDiscountRupiah * 100) : null,
            'min_transaction_cents' => (int) round($minTrxRupiah * 100),
            'quota' => ($data['quota'] ?? null) !== null && $data['quota'] !== '' ? (int) $data['quota'] : null,
            'per_user_limit' => (int) ($data['per_user_limit'] ?? 1),
            'budget_limit_cents' => ($budgetLimitRupiah !== null && $budgetLimitRupiah !== '') ? (int) round((float) $budgetLimitRupiah * 100) : null,
            'target_category_id' => ! empty($data['target_category_id']) ? (int) $data['target_category_id'] : null,
            'target_user_tier_id' => ! empty($data['target_user_tier_id']) ? (int) $data['target_user_tier_id'] : null,
            'starts_at' => ! empty($data['starts_at']) ? $data['starts_at'] : null,
            'ends_at' => ! empty($data['ends_at']) ? $data['ends_at'] : null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ];
    }
}
