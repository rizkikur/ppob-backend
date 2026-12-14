<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\Admin;
use App\Domain\Auth\Models\User;
use App\Domain\Notification\Services\NotificationService;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Wallet\Models\TopupRequest;
use App\Domain\Wallet\Models\WalletMutation;
use App\Domain\Wallet\Services\WalletService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminFinanceService
{
    public function __construct(
        protected AdminAuditLogService $auditLogService,
        protected WalletService $walletService
    ) {}

    /**
     * Topup Summary Metrics.
     *
     * @return array{pending_count: int, pending_amount_cents: int, today_approved_amount_cents: int}
     */
    public function getTopupSummaryMetrics(): array
    {
        $now = now();
        $pending = TopupRequest::query()->awaitingReview($now);
        $pendingCount = (clone $pending)->count();
        $pendingAmountCents = (int) $pending->sum('amount_cents');
        $today = $now->toImmutable()->setTimezone('Asia/Jakarta')->startOfDay();
        $todayApprovedCents = (int) TopupRequest::where('status', TopupRequest::STATUS_PAID)
            ->where('confirmed_at', '>=', $today->setTimezone(config('app.timezone')))
            ->where('confirmed_at', '<', $today->addDay()->setTimezone(config('app.timezone')))
            ->sum('amount_cents');

        return [
            'pending_count' => $pendingCount,
            'pending_amount_cents' => $pendingAmountCents,
            'today_approved_amount_cents' => $todayApprovedCents,
        ];
    }

    /**
     * Build filtered query for topup requests (reused by UI pagination and async export).
     *
     * @param  array{status?: string, search?: string, start_date?: string, end_date?: string}  $filters
     */
    public function buildTopupQuery(array $filters = []): Builder
    {
        $query = TopupRequest::query()->with('user');

        if (($filters['status'] ?? null) === TopupRequest::STATUS_PENDING) {
            $query->awaitingReview(now());
        } elseif (($filters['status'] ?? null) === TopupRequest::STATUS_EXPIRED) {
            $query->withClosedPaymentWindow(now());
        } elseif (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $start = $filters['start_date'] ?? null;
        $end = $filters['end_date'] ?? null;
        if ($start && $end && $start > $end) {
            [$start, $end] = [$end, $start];
        }
        if ($start) {
            $query->where('created_at', '>=', CarbonImmutable::parse($start, 'Asia/Jakarta')->startOfDay()->setTimezone(config('app.timezone')));
        }
        if ($end) {
            $query->where('created_at', '<', CarbonImmutable::parse($end, 'Asia/Jakarta')->startOfDay()->addDay()->setTimezone(config('app.timezone')));
        }

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('gateway_ref', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });

                if (ctype_digit($search) && (string) (int) $search === $search) {
                    $q->orWhereKey((int) $search);
                }
            });
        }

        return $query->latest('id');
    }

    /**
     * Get paginated topup requests with filters.
     *
     * @param  array{status?: string, search?: string, start_date?: string, end_date?: string}  $filters
     */
    public function getTopupRequests(array $filters = [], int $perPage = 15): Paginator
    {
        return $this->buildTopupQuery($filters)->simplePaginate($perPage)->withQueryString();
    }

    /**
     * Approve manual topup request and credit user wallet with row lock.
     */
    public function approveTopup(
        TopupRequest $topup,
        Admin $admin,
        ?string $notes = null,
        ?int $verifiedAmountCents = null,
        ?CarbonImmutable $bankReceivedAt = null,
        ?string $bankTransferReference = null,
    ): TopupRequest {
        $creditedNow = false;

        $result = DB::transaction(function () use ($topup, $admin, $notes, $verifiedAmountCents, $bankReceivedAt, $bankTransferReference, &$creditedNow) {
            /** @var TopupRequest $locked */
            $locked = TopupRequest::where('id', $topup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isManualTransfer()) {
                throw new BusinessException('TOPUP_NOT_MANUAL', 'Top-up melalui payment gateway mengikuti konfirmasi pembayaran dari gateway.');
            }

            if ($locked->isPaid()) {
                return $locked;
            }

            if ($locked->requiresReconciliation()) {
                return $locked;
            }

            if (! $locked->canReviewManualTransfer()) {
                throw new BusinessException('TOPUP_NOT_PENDING', "Tiket topup #{$locked->id} sudah berstatus {$locked->status} dan tidak dapat disetujui.");
            }

            $now = now();
            $reference = filled($bankTransferReference) ? mb_strtoupper(trim($bankTransferReference)) : null;
            if (($locked->expires_at !== null || $locked->transferWindowClosed($now) || $reference !== null || $bankReceivedAt !== null)
                && ($bankReceivedAt === null || $reference === null)) {
                throw new BusinessException('TOPUP_BANK_VERIFICATION_REQUIRED', 'Isi waktu dana masuk (WIB) dan referensi mutasi setelah mencocokkan rekening tujuan dan nominal.');
            }
            if ($bankReceivedAt !== null && ($bankReceivedAt->lt($locked->created_at) || $bankReceivedAt->gt($now))) {
                throw new BusinessException('TOPUP_BANK_TIME_INVALID', 'Waktu dana masuk harus berada antara waktu tiket dibuat dan waktu saat ini.');
            }
            if ($reference !== null && TopupRequest::where('bank_transfer_reference', $reference)->exists()) {
                throw new BusinessException('TOPUP_BANK_TRANSFER_ALREADY_USED', 'Referensi mutasi bank sudah dipakai. Periksa kembali sebelum menyetujui tiket.');
            }

            $expectedTransferCents = $locked->expectedTransferCents();
            $actualVerifiedCents = $verifiedAmountCents ?? $expectedTransferCents;

            if ($actualVerifiedCents <= 0) {
                throw new BusinessException('INVALID_VERIFIED_AMOUNT', 'Nominal aktual yang diterima harus lebih dari Rp 0.');
            }

            if ($actualVerifiedCents !== $expectedTransferCents && blank($notes)) {
                throw new BusinessException('NOTES_REQUIRED_FOR_DISCREPANCY', 'Catatan verifikasi wajib diisi jika nominal aktual berbeda dari total transfer yang seharusnya.');
            }

            if ($bankReceivedAt !== null && $locked->expires_at !== null && $bankReceivedAt->gte($locked->expires_at)) {
                $locked->update([
                    'status' => TopupRequest::STATUS_EXPIRED,
                    'bank_received_at' => $bankReceivedAt->setTimezone(config('app.timezone')),
                    'bank_transfer_reference' => $reference,
                    'verified_amount_cents' => $actualVerifiedCents,
                ]);
                $this->auditLogService->log(
                    admin: $admin,
                    action: 'finance.topup_late_transfer',
                    target: $locked,
                    changes: [
                        'bank_received_at' => $bankReceivedAt->toISOString(),
                        'bank_transfer_reference' => $reference,
                        'verified_amount_cents' => $actualVerifiedCents,
                        'notes' => $notes,
                    ],
                    reason: 'Dana masuk pada atau setelah batas waktu transfer.'
                );

                return $locked;
            }

            $uniqueCodeRevenueCents = max(0, $actualVerifiedCents - $locked->amount_cents->toCents());

            // Credit wallet with principal amount only (unique code revenue is recorded separately on approval)
            $this->walletService->credit(
                user: $locked->user,
                amount: $locked->amount_cents,
                referenceType: WalletMutation::REF_TOPUP,
                referenceId: $locked->id,
                note: "Manual topup disetujui oleh {$admin->name}. ".($notes ?? 'Bukti transfer valid.')
            );

            $locked->update([
                'status' => TopupRequest::STATUS_PAID,
                'paid_at' => $now,
                'confirmed_by' => $admin->id,
                'confirmed_at' => $now,
                'bank_received_at' => $bankReceivedAt?->setTimezone(config('app.timezone')),
                'bank_transfer_reference' => $reference,
                'verified_amount_cents' => $actualVerifiedCents,
                'unique_code_revenue_cents' => $uniqueCodeRevenueCents,
            ]);

            $this->auditLogService->log(
                admin: $admin,
                action: 'finance.topup_approved',
                target: $locked,
                changes: [
                    'amount_cents' => $locked->amount_cents->toCents(),
                    'unique_code' => $locked->unique_code,
                    'total_transfer_cents' => $expectedTransferCents,
                    'verified_amount_cents' => $actualVerifiedCents,
                    'unique_code_revenue_cents' => $uniqueCodeRevenueCents,
                    'user_id' => $locked->user_id,
                    'notes' => $notes,
                    'bank_received_at' => $bankReceivedAt?->toISOString(),
                    'bank_transfer_reference' => $reference,
                ],
                reason: "Approval tiket topup #{$locked->id} sebesar Rp ".number_format($locked->amount_cents->toCents() / 100, 0, ',', '.')
            );

            $creditedNow = true;

            return $locked->fresh();
        });

        if ($creditedNow) {
            app(NotificationService::class)->notifyTopupPaid($result);
        }

        return $result;
    }

    /**
     * Reject manual topup request.
     */
    public function rejectTopup(TopupRequest $topup, Admin $admin, string $reason): TopupRequest
    {
        return DB::transaction(function () use ($topup, $admin, $reason) {
            /** @var TopupRequest $locked */
            $locked = TopupRequest::where('id', $topup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isManualTransfer()) {
                throw new BusinessException('TOPUP_NOT_MANUAL', 'Top-up melalui payment gateway mengikuti konfirmasi pembayaran dari gateway.');
            }

            if (! $locked->canReviewManualTransfer()) {
                throw new BusinessException('TOPUP_NOT_PENDING', "Tiket topup #{$locked->id} sudah berstatus {$locked->status} dan tidak dapat ditolak.");
            }

            $locked->update([
                'status' => TopupRequest::STATUS_FAILED,
                'confirmed_by' => $admin->id,
                'confirmed_at' => now(),
            ]);

            $this->auditLogService->log(
                admin: $admin,
                action: 'finance.topup_rejected',
                target: $locked,
                changes: [
                    'status' => 'failed',
                    'reason' => $reason,
                ],
                reason: "Penolakan tiket topup #{$locked->id}: {$reason}"
            );

            return $locked->fresh();
        });
    }

    /**
     * Execute manual balance adjustment (Credit / Debit) with mandatory audit reason.
     */
    public function processAdjustment(User $user, string $type, int $amountCents, Admin $admin, string $reason): WalletMutation
    {
        $normalizedType = strtolower($type);
        $amount = Money::fromCents($amountCents);

        if ($normalizedType === 'credit') {
            $mutation = $this->walletService->credit(
                user: $user,
                amount: $amount,
                referenceType: 'adjustment',
                referenceId: null,
                note: "Manual Adjustment Credit oleh {$admin->name}: {$reason}"
            );
        } else {
            $mutation = $this->walletService->debit(
                user: $user,
                amount: $amount,
                referenceType: 'adjustment',
                referenceId: null,
                note: "Manual Adjustment Debit oleh {$admin->name}: {$reason}"
            );
        }

        $this->auditLogService->log(
            admin: $admin,
            action: 'finance.balance_adjusted',
            target: $user,
            changes: [
                'type' => $normalizedType,
                'amount_cents' => $amountCents,
                'balance_after_cents' => $mutation->balance_after_cents,
            ],
            reason: "Penyesuaian saldo pengguna {$user->name}: {$reason}"
        );

        return $mutation;
    }

    /**
     * Get paginated wallet mutations for ledger viewer.
     *
     * @param  array{type?: string, reference_type?: string, search?: string, start_date?: string, end_date?: string}  $filters
     */
    /**
     * Build filtered query for wallet ledger mutations (reused by UI pagination and async export).
     *
     * @param  array{type?: string, reference_type?: string, search?: string, start_date?: string, end_date?: string}  $filters
     */
    public function buildLedgerQuery(array $filters = []): Builder
    {
        $query = WalletMutation::query()->with(['user']);

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['reference_type'])) {
            $query->where('reference_type', $filters['reference_type']);
        }

        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $start = min($filters['start_date'], $filters['end_date']);
            $end = max($filters['start_date'], $filters['end_date']);
            $query->whereBetween('created_at', [
                Carbon::parse($start)->startOfDay(),
                Carbon::parse($end)->endOfDay(),
            ]);
        } elseif (! empty($filters['start_date'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['start_date'])->startOfDay());
        } elseif (! empty($filters['end_date'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['end_date'])->endOfDay());
        }

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->whereHas('user', function ($uq) use ($search) {
                $uq->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        return $query->latest('id');
    }

    /**
     * Query paginated wallet ledger mutations with filters.
     *
     * @param  array{type?: string, reference_type?: string, search?: string, start_date?: string, end_date?: string}  $filters
     */
    public function getLedgerMutations(array $filters = [], int $perPage = 25): Paginator
    {
        return $this->buildLedgerQuery($filters)
            ->with(['user.wallet'])
            ->simplePaginate($perPage)
            ->withQueryString();
    }

    /**
     * Stream CSV export of wallet ledger mutations.
     *
     * @param  array{type?: string, reference_type?: string, search?: string, start_date?: string, end_date?: string}  $filters
     */
    public function streamExportLedgerCsv(array $filters = []): StreamedResponse
    {
        $query = $this->buildLedgerQuery($filters);

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="ledger_mutations_'.now()->format('Ymd_His').'.csv"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($query) {
            $handle = fopen('php://output', 'w');
            // Write UTF-8 BOM for Excel compatibility
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            // CSV Header
            fputcsv($handle, [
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
            ]);

            // Cursor stream to keep memory minimal
            foreach ($query->cursor() as $row) {
                $amountCents = $row->amount_cents instanceof Money
                    ? $row->amount_cents->toCents()
                    : (int) $row->amount_cents;

                $balanceAfterCents = $row->balance_after_cents instanceof Money
                    ? $row->balance_after_cents->toCents()
                    : (int) $row->balance_after_cents;

                fputcsv($handle, [
                    $row->id,
                    $row->created_at?->format('Y-m-d H:i:s'),
                    $row->user_id,
                    $row->user?->name ?? 'User Terhapus',
                    $row->user?->email ?: $row->user?->phone,
                    strtoupper($row->type),
                    number_format($amountCents / 100, 2, '.', ''),
                    number_format($balanceAfterCents / 100, 2, '.', ''),
                    $row->reference_type,
                    $row->reference_id ?? '-',
                    $row->note ?? '-',
                ]);
            }

            fclose($handle);
        }, 200, $headers);
    }
}
