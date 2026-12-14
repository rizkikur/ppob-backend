<?php

namespace App\Domain\Admin\Http\Controllers\V2\Finance;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Http\Requests\ApproveTopupRequest;
use App\Domain\Admin\Http\Requests\RejectTopupRequest;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Admin\Services\AdminFinanceService;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Domain\Wallet\Models\TopupRequest;
use App\Domain\Wallet\Models\WalletMutation;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminTopupApprovalController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminFinanceService $financeService
    ) {}

    /**
     * List all Top-Up Requests with status filter & metrics.
     */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:pending,paid,failed,expired'],
            'search' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (! $request->query->has('status')) {
            $filters['status'] = TopupRequest::STATUS_PENDING;
        } else {
            $filters['status'] ??= '';
        }

        $topups = $this->financeService->getTopupRequests($filters, 15);

        if ($request->ajax() || $request->header('X-Live-Refresh') === '1') {
            return view($this->adminView('admin.finance.topups.components._topup_table'), [
                'topups' => $topups,
            ]);
        }

        $metrics = $this->financeService->getTopupSummaryMetrics();

        return view($this->adminView('admin.finance.topups.index'), [
            'topups' => $topups,
            'metrics' => $metrics,
            'filters' => $filters,
        ]);
    }

    /**
     * Show detail of a topup request.
     */
    public function show(TopupRequest $topup): View
    {
        $topup->loadMissing('user.wallet');

        $mutation = WalletMutation::query()
            ->where('user_id', $topup->user_id)
            ->where('reference_type', WalletMutation::REF_TOPUP)
            ->where('reference_id', $topup->id)
            ->where('type', WalletMutation::TYPE_CREDIT)
            ->latest('id')
            ->first();

        $decision = AdminAuditLog::with('admin')
            ->where('target_type', class_basename($topup))
            ->where('target_id', (string) $topup->id)
            ->whereIn('action', ['finance.topup_approved', 'finance.topup_rejected'])
            ->latest('id')
            ->first();

        return view($this->adminView('admin.finance.topups.show'), [
            'topup' => $topup,
            'mutation' => $mutation,
            'decision' => $decision,
        ]);
    }

    /**
     * Serve private transfer proof image securely to authorized admin.
     */
    public function proof(TopupRequest $topup): StreamedResponse
    {
        if (! $topup->proof_path || ! Storage::disk('local')->exists($topup->proof_path)) {
            abort(404, 'Bukti transfer tidak ditemukan.');
        }

        return Storage::disk('local')->response($topup->proof_path);
    }

    /**
     * Approve topup request and credit user wallet.
     */
    public function approve(ApproveTopupRequest $request, TopupRequest $topup): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $verifiedRupiah = $request->validated('verified_amount_rupiah');
        $verifiedAmountCents = $verifiedRupiah !== null
            ? (int) round(((float) $verifiedRupiah) * 100)
            : null;
        $bankReceivedAt = $request->validated('bank_received_at');

        try {
            $result = $this->financeService->approveTopup(
                $topup,
                $admin,
                $request->validated('notes'),
                $verifiedAmountCents,
                $bankReceivedAt === null ? null : CarbonImmutable::parse($bankReceivedAt, 'Asia/Jakarta'),
                $request->validated('bank_transfer_reference')
            );
        } catch (BusinessException $exception) {
            return redirect()->route($this->adminRoute('admin.finance.topups.show'), $topup)->withInput()->with('error', $exception->getMessage());
        } catch (UniqueConstraintViolationException $exception) {
            $reference = $request->validated('bank_transfer_reference');
            if ($reference === null || ! TopupRequest::where('bank_transfer_reference', mb_strtoupper(trim($reference)))->exists()) {
                throw $exception;
            }

            return redirect()->route($this->adminRoute('admin.finance.topups.show'), $topup)->withInput()->with('error', 'Referensi mutasi bank sudah dipakai. Periksa kembali sebelum menyetujui tiket.');
        }

        if ($result->requiresReconciliation()) {
            return redirect()->route($this->adminRoute('admin.finance.topups.show'), $topup)
                ->with('success', 'Dana melewati batas transfer dan tercatat untuk rekonsiliasi Finance. Saldo belum dikreditkan.');
        }

        return redirect()
            ->route($this->adminRoute('admin.finance.topups.show'), $topup)
            ->with('success', 'Top-up sudah disetujui. Rincian kredit tersedia di mutasi saldo.');
    }

    /**
     * Reject topup request with mandatory reason.
     */
    public function reject(RejectTopupRequest $request, TopupRequest $topup): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        try {
            $this->financeService->rejectTopup($topup, $admin, $request->validated('reason'));
        } catch (BusinessException $exception) {
            return redirect()->route($this->adminRoute('admin.finance.topups.show'), $topup)->with('error', $exception->getMessage());
        }

        return redirect()
            ->route($this->adminRoute('admin.finance.topups.show'), $topup)
            ->with('success', 'Top-up ditolak. Alasan penolakan disimpan di riwayat persetujuan.');
    }
}
