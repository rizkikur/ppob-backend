<?php

namespace App\Domain\Admin\Http\Controllers\V2\User;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Http\Requests\AdjustUserBalanceRequest;
use App\Domain\Admin\Http\Requests\UpdateUserPhoneRequest;
use App\Domain\Admin\Http\Requests\UpdateUserTierRequest;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Services\AdminUserManagementService;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Partner\Models\Partner;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminUserManagementService $userService
    ) {}

    /**
     * Display a paginated list of mobile app users with search & filters.
     */
    public function index(Request $request): View
    {
        $filters = [
            'search' => $request->input('search'),
            'user_tier_id' => $request->input('user_tier_id'),
            'is_active' => $request->input('is_active'),
            'is_verified' => $request->input('is_verified'),
        ];

        $users = $this->userService->getUsersWithMetrics($filters, 15);

        if ($request->ajax() || $request->header('X-Live-Refresh') === '1') {
            return view($this->adminView('admin.users.components._user_table'), [
                'users' => $users,
            ]);
        }

        $metrics = $this->userService->getUserSummaryMetrics();
        $tiers = UserTier::orderBy('id')->get();

        return view($this->adminView('admin.users.index'), [
            'users' => $users,
            'metrics' => $metrics,
            'tiers' => $tiers,
            'filters' => $filters,
        ]);
    }

    /**
     * Display detailed profile, wallet, mutations, and transactions of a user.
     */
    public function show(Request $request, User $user): View
    {
        $user->loadMissing([
            'tier',
            'wallet.mutations' => fn ($q) => $q->latest()->limit(15),
            'transactions' => fn ($q) => $q->with('product')->latest()->limit(15),
        ]);

        $tiers = UserTier::orderBy('id')->get();
        $partner = Partner::with([
            'webhookDeliveries' => fn ($q) => $q->latest()->limit(15),
            'productPrices.product',
            'routingRules.preferredProvider',
        ])->where('user_id', $user->id)->first();

        $allProducts = $partner ? Product::orderBy('name')->get(['id', 'sku_code', 'name', 'base_price_cents']) : collect();
        $allProviders = $partner ? Provider::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']) : collect();
        $allCategories = $partner ? ProductCategory::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']) : collect();
        $request->validate([
            'catalog_search' => ['nullable', 'string', 'max:100'],
        ]);
        $catalogSearch = trim((string) $request->input('catalog_search', ''));
        $catalogProducts = $partner
            ? Product::query()
                ->active()
                ->select(['id', 'sku_code', 'name', 'product_type'])
                ->withExists([
                    'catalogPartners as has_partner_catalog_access' => fn ($query) => $query->where('partners.id', $partner->id),
                ])
                ->when($catalogSearch !== '', function ($query) use ($catalogSearch) {
                    $query->where(function ($productQuery) use ($catalogSearch) {
                        $productQuery->where('sku_code', $catalogSearch)
                            ->orWhere('name', 'like', "{$catalogSearch}%");
                    });
                })
                ->orderBy('name')
                ->simplePaginate(15, ['*'], 'catalog_page')
                ->withQueryString()
            : collect();

        return view($this->adminView('admin.users.show'), [
            'user' => $user,
            'tiers' => $tiers,
            'partner' => $partner,
            'allProducts' => $allProducts,
            'allProviders' => $allProviders,
            'allCategories' => $allCategories,
            'catalogProducts' => $catalogProducts,
            'catalogSearch' => $catalogSearch,
        ]);
    }

    /**
     * Toggle active/suspended status of a user.
     */
    public function toggleStatus(User $user, Request $request): RedirectResponse
    {
        $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $newStatus = $this->userService->toggleUserStatus(
            user: $user,
            admin: $admin,
            reason: $request->input('reason')
        );

        $statusText = $newStatus ? 'diaktifkan kembali' : 'ditangguhkan (SUSPENDED)';

        return redirect()
            ->back()
            ->with('success', "Akun pengguna {$user->name} berhasil {$statusText}.");
    }

    /**
     * Toggle KYC / identity verification status of a user.
     */
    public function toggleKyc(User $user, Request $request): RedirectResponse
    {
        $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $newStatus = $this->userService->toggleKycStatus(
            user: $user,
            admin: $admin,
            reason: $request->input('reason')
        );

        $statusText = $newStatus ? 'TERVERIFIKASI (KYC Disetujui)' : 'dibatalkan status verifikasinya';

        return redirect()
            ->back()
            ->with('success', "Status KYC pengguna {$user->name} berhasil diubah menjadi {$statusText}.");
    }

    /**
     * Toggle email verification status of a user (for dev/admin support).
     */
    public function toggleEmailVerification(User $user): RedirectResponse
    {
        if (! $user->email) {
            return redirect()
                ->back()
                ->with('error', "Pengguna {$user->name} belum memiliki alamat email.");
        }

        $isNowVerified = $user->email_verified_at === null;
        $user->forceFill([
            'email_verified_at' => $isNowVerified ? now() : null,
        ])->save();

        $statusText = $isNowVerified ? 'Terverifikasi' : 'Belum Terverifikasi';

        return redirect()
            ->back()
            ->with('success', "Status verifikasi email {$user->email} diubah menjadi {$statusText}.");
    }

    /**
     * Update user tier / price level.
     */
    public function updateTier(User $user, UpdateUserTierRequest $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $this->userService->updateUserTier(
            user: $user,
            tierId: (int) $request->validated('user_tier_id'),
            admin: $admin
        );

        return redirect()
            ->back()
            ->with('success', "Level tier pengguna {$user->name} berhasil diperbarui.");
    }

    /**
     * Update user login phone number.
     */
    public function updatePhone(User $user, UpdateUserPhoneRequest $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $updated = $this->userService->updateUserPhone(
            user: $user,
            newPhone: $request->validated('phone'),
            admin: $admin,
            reason: $request->validated('reason')
        );

        return redirect()
            ->back()
            ->with('success', "Nomor HP pengguna {$updated->name} berhasil diubah menjadi {$updated->phone}. Seluruh sesi login lama telah diakhiri.");
    }

    /**
     * Reset transaction PIN.
     */
    public function resetPin(User $user, Request $request): RedirectResponse
    {
        $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $this->userService->resetPin(
            user: $user,
            admin: $admin,
            reason: $request->input('reason')
        );

        return redirect()
            ->back()
            ->with('success', "PIN transaksi pengguna {$user->name} berhasil direset. Pengguna akan diminta membuat PIN baru.");
    }

    /**
     * Adjust user wallet balance manually (Credit / Debit).
     */
    public function adjustBalance(User $user, AdjustUserBalanceRequest $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $type = $request->validated('type');
        $amountCents = (int) round((float) $request->validated('amount') * 100);
        $note = $request->validated('note');

        try {
            $this->userService->adjustBalance(
                user: $user,
                type: $type,
                amountCents: $amountCents,
                admin: $admin,
                note: $note
            );

            $typeLabel = $type === 'credit' ? 'Penambahan' : 'Pemotongan';

            return redirect()
                ->back()
                ->with('success', "{$typeLabel} saldo pengguna {$user->name} sebesar Rp ".number_format($amountCents / 100, 0, ',', '.').' berhasil diproses.');
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->withErrors(['amount' => $e->getMessage()]);
        }
    }
}
