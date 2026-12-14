<?php

namespace App\Domain\Admin\Http\Controllers\V2\Finance;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Http\Requests\WalletAdjustmentRequest;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Services\AdminFinanceService;
use App\Domain\Auth\Models\User;
use App\Domain\Wallet\Models\WalletMutation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminWalletAdjustmentController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminFinanceService $financeService
    ) {}

    /**
     * Show form to manually adjust user/partner balance.
     */
    public function create(Request $request): View
    {
        $selectedUserId = $request->input('user_id');
        $selectedUser = $selectedUserId ? User::with('wallet')->find($selectedUserId) : null;

        // Recent users / partners for quick select
        $users = User::with('wallet')
            ->latest('id')
            ->limit(20)
            ->get(['id', 'name', 'email', 'phone', 'role']);

        if ($selectedUser && ! $users->contains('id', $selectedUser->id)) {
            $users->prepend($selectedUser);
        }

        $recentAdjustments = WalletMutation::with('user')
            ->where('reference_type', 'adjustment')
            ->latest('id')
            ->limit(8)
            ->get();

        $todayStats = [
            'count' => WalletMutation::where('reference_type', 'adjustment')
                ->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
                ->count(),
            'credit_cents' => (int) WalletMutation::where('reference_type', 'adjustment')
                ->where('type', WalletMutation::TYPE_CREDIT)
                ->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
                ->sum('amount_cents'),
            'debit_cents' => (int) WalletMutation::where('reference_type', 'adjustment')
                ->where('type', WalletMutation::TYPE_DEBIT)
                ->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
                ->sum('amount_cents'),
        ];

        return view($this->adminView('admin.finance.adjustments.create'), [
            'selectedUser' => $selectedUser,
            'users' => $users,
            'recentAdjustments' => $recentAdjustments,
            'todayStats' => $todayStats,
        ]);
    }

    /**
     * Store and execute manual balance adjustment.
     */
    public function store(WalletAdjustmentRequest $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        /** @var User $user */
        $user = User::findOrFail($request->validated('user_id'));

        $type = $request->validated('type');
        $amountCents = (int) round((float) $request->validated('amount') * 100);
        $reason = $request->validated('reason');

        try {
            $mutation = $this->financeService->processAdjustment(
                user: $user,
                type: $type,
                amountCents: $amountCents,
                admin: $admin,
                reason: $reason
            );

            $typeLabel = strtolower($type) === 'credit' ? 'Penambahan (Credit)' : 'Pemotongan (Debit)';

            return redirect()
                ->route($this->adminRoute('admin.finance.ledger.index'), ['search' => $user->phone ?: $user->email])
                ->with('success', "{$typeLabel} saldo sebesar Rp ".number_format($amountCents / 100, 0, ',', '.')." untuk pengguna {$user->name} berhasil dicatat di mutasi ledger.");
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['amount' => $e->getMessage()]);
        }
    }
}
