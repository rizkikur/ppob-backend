<?php

namespace App\Domain\Admin\Http\Controllers\V2\Product;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Http\Requests\UpdateTierPricesRequest;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Admin\Services\AdminProductManagementService;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Partner\Models\PartnerProductPrice;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\ProductTierPrice;
use App\Domain\Product\Models\Provider;
use App\Domain\Shared\ValueObjects\Money;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminProductPriceController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminProductManagementService $productService
    ) {}

    /**
     * Display Daftar Harga & Konfigurasi Margin (Stitch V2).
     */
    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'category_id', 'provider_id', 'is_active']);

        $query = Product::query()
            ->with([
                'category:id,name',
                'operator:id,name',
                'provider:id,name',
                'tierPrices.userTier:id,name,label',
            ]);

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('sku_code', 'like', "%{$q}%");
            });
        }

        if (! empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (! empty($filters['provider_id'])) {
            $query->where('provider_id', (int) $filters['provider_id']);
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        $products = $query->orderBy('name')->simplePaginate(20)->withQueryString();
        $tiers = UserTier::query()->orderBy('id')->get();

        if ($request->ajax() || $request->header('X-Live-Refresh') === '1') {
            return view('admin.v2.products.prices.components._price_table', [
                'products' => $products,
                'tiers' => $tiers,
            ]);
        }

        $categories = ProductCategory::query()->orderBy('name')->get(['id', 'name']);
        $providers = Provider::query()->orderBy('name')->get(['id', 'name']);

        $allProductsCount = Product::query()->count();
        $activeCount = Product::query()->where('is_active', true)->count();
        $avgFeeCents = (int) round((float) (Product::query()->avg('admin_fee_cents') ?? 0));
        $lowMarginCount = ProductTierPrice::query()
            ->join('products', 'products.id', '=', 'product_tier_prices.product_id')
            ->whereRaw('(product_tier_prices.sell_price_cents - products.base_price_cents) < 15000')
            ->count();

        return view('admin.v2.products.prices.index', [
            'products' => $products,
            'tiers' => $tiers,
            'categories' => $categories,
            'providers' => $providers,
            'filters' => $filters,
            'priceKpi' => [
                'total_count' => $allProductsCount,
                'active_count' => $activeCount,
                'avg_margin_rupiah' => (int) round($avgFeeCents / 100),
                'low_margin_count' => $lowMarginCount,
            ],
        ]);
    }

    /**
     * Show Detail / Edit Harga view for a single product (Stitch V2).
     */
    public function edit(Product $product): View
    {
        $product->loadMissing([
            'category',
            'operator',
            'provider',
            'tierPrices.userTier',
            'supplierRoutes.provider',
        ]);

        $tiers = UserTier::query()->orderBy('id')->get();
        $tierPricesMap = $product->tierPrices->mapWithKeys(function ($tp) {
            $cents = $tp->sell_price_cents instanceof Money
                ? $tp->sell_price_cents->toCents()
                : (int) $tp->sell_price_cents;

            return [$tp->user_tier_id => (int) round($cents / 100)];
        })->all();

        $partnerOverridesCount = PartnerProductPrice::query()
            ->where('product_id', $product->id)
            ->where('is_active', true)
            ->count();

        return view('admin.v2.products.prices.edit', [
            'product' => $product,
            'tiers' => $tiers,
            'tierPricesMap' => $tierPricesMap,
            'partnerOverridesCount' => $partnerOverridesCount,
        ]);
    }

    /**
     * Update tier pricing matrix for a product.
     */
    public function updatePrices(UpdateTierPricesRequest $request, Product $product): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $redirectRoute = $request->routeIs('admin.v2.products.prices.*')
            ? 'admin.v2.products.prices.edit'
            : $this->adminRoute('admin.products.edit');

        try {
            $this->productService->updateTierPrices(
                product: $product,
                tierPrices: $request->validated('tier_prices'),
                admin: $admin
            );

            return redirect()
                ->route($redirectRoute, $product)
                ->with('success', "Matriks harga tier untuk produk {$product->sku_code} berhasil diperbarui.");
        } catch (ValidationException $e) {
            return redirect()
                ->route($redirectRoute, $product)
                ->withErrors($e->errors());
        }
    }

    /**
     * Bulk adjust tier selling prices across products.
     */
    public function bulkUpdatePrices(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'adjustment_type' => ['required', 'string', 'in:fixed,percentage'],
            'direction' => ['required', 'string', 'in:increase,decrease'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = auth('admin')->user();

        $result = $this->productService->bulkAdjustPrices($validated, $admin);

        $msg = "Penyesuaian harga massal selesai: {$result['updated_count']} produk diperbarui.";
        if ($result['skipped_count'] > 0) {
            $msg .= " Sebanyak {$result['skipped_count']} harga tier dilewati demi mencegah margin negatif (di bawah modal).";
        }

        return back()->with('success', $msg);
    }

    /**
     * Display Mesin Aturan Harga & Margin Otomatis (Stitch V2).
     */
    public function rules(Request $request): View
    {
        $q = trim((string) $request->input('q', ''));
        $priority = (string) $request->input('priority', '');

        $tiers = UserTier::query()->withCount('users')->orderBy('id')->get();
        $categories = ProductCategory::query()->withCount('products')->orderBy('name')->get();
        $providers = Provider::query()->orderBy('name')->get(['id', 'name']);

        $partnerRulesQuery = PartnerProductPrice::query()
            ->with(['partner:id,name,code', 'product:id,sku_code,name,base_price_cents']);

        if ($q !== '') {
            $partnerRulesQuery->where(function ($sub) use ($q) {
                $sub->whereHas('partner', fn ($pq) => $pq->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"))
                    ->orWhereHas('product', fn ($prq) => $prq->where('name', 'like', "%{$q}%")->orWhere('sku_code', 'like', "%{$q}%"));
            });
        }

        $partnerOverrides = $partnerRulesQuery->latest('id')->simplePaginate(15)->withQueryString();

        return view('admin.v2.products.rules.index', [
            'tiers' => $tiers,
            'categories' => $categories,
            'providers' => $providers,
            'partnerOverrides' => $partnerOverrides,
            'totalProducts' => Product::query()->count(),
            'totalPartnerOverrides' => PartnerProductPrice::query()->where('is_active', true)->count(),
            'totalTierPrices' => ProductTierPrice::query()->count(),
            'filters' => ['q' => $q, 'priority' => $priority],
        ]);
    }

    /**
     * Display Riwayat & Log Audit Perubahan Harga (Stitch V2).
     */
    public function history(Request $request): View
    {
        $pricingActions = [
            'product.create',
            'product.update',
            'product.tier_prices_update',
            'product.bulk_price_adjustment',
            'partner.pricing_update',
        ];

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'action' => ['nullable', 'string', 'in:'.implode(',', $pricingActions)],
            'admin_id' => ['nullable', 'integer', 'exists:admins,id'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $filters = $request->only(['q', 'action', 'admin_id', 'start_date', 'end_date']);

        $query = AdminAuditLog::query()
            ->with('admin:id,name,email')
            ->whereIn('action', $pricingActions);

        if (! empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        if (! empty($filters['admin_id'])) {
            $query->where('admin_id', (int) $filters['admin_id']);
        }

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($sub) use ($q) {
                $sub->where('reason', 'like', "%{$q}%")
                    ->orWhere('target_id', 'like', "%{$q}%");
            });
        }

        if (! empty($validated['start_date']) && ! empty($validated['end_date'])) {
            $start = min($validated['start_date'], $validated['end_date']);
            $end = max($validated['start_date'], $validated['end_date']);
            $query->whereBetween('created_at', [Carbon::parse($start)->startOfDay(), Carbon::parse($end)->endOfDay()]);
        } elseif (! empty($validated['start_date'])) {
            $query->where('created_at', '>=', Carbon::parse($validated['start_date'])->startOfDay());
        } elseif (! empty($validated['end_date'])) {
            $query->where('created_at', '<=', Carbon::parse($validated['end_date'])->endOfDay());
        }

        $logs = $query->latest('id')->simplePaginate(20)->withQueryString();

        if ($request->ajax() || $request->header('X-Live-Refresh') === '1') {
            return view('admin.v2.products.history.components._history_table', [
                'logs' => $logs,
            ]);
        }

        $admins = Admin::query()->orderBy('name')->get(['id', 'name']);

        $monthStart = now()->startOfMonth();
        $historyKpi = [
            'month_total' => AdminAuditLog::query()->whereIn('action', $pricingActions)->where('created_at', '>=', $monthStart)->count(),
            'tier_updates' => AdminAuditLog::query()->where('action', 'product.tier_prices_update')->where('created_at', '>=', $monthStart)->count(),
            'bulk_updates' => AdminAuditLog::query()->where('action', 'product.bulk_price_adjustment')->where('created_at', '>=', $monthStart)->count(),
        ];

        return view('admin.v2.products.history.index', [
            'logs' => $logs,
            'admins' => $admins,
            'filters' => $filters,
            'historyKpi' => $historyKpi,
        ]);
    }
}
