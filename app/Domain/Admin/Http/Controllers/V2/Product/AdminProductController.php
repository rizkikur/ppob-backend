<?php

namespace App\Domain\Admin\Http\Controllers\V2\Product;

use App\Domain\Admin\Http\Requests\StoreProductRequest;
use App\Domain\Admin\Http\Requests\UpdateProductRequest;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Services\AdminProductManagementService;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Product\Models\Operator;
use App\Domain\Product\Models\Product;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Product\Models\Provider;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminProductController extends Controller
{
    public function __construct(
        protected AdminProductManagementService $productService
    ) {}

    /**
     * Display the V2 product catalog with filters and summary metrics.
     */
    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'category_id', 'operator_id', 'provider_id', 'is_active', 'product_type']);
        $products = $this->productService->filterProducts($filters);

        if ($request->ajax() || $request->header('X-Live-Refresh') === '1') {
            return view('admin.v2.products.components._product_table', compact('products'));
        }

        $categories = ProductCategory::query()->orderBy('name')->get(['id', 'name']);
        $operators = Operator::query()->active()->orderBy('name')->get(['id', 'name']);
        $providers = Provider::query()->orderBy('name')->get(['id', 'name']);
        $averageAdminFeeCents = (int) round((float) (Product::query()->avg('admin_fee_cents') ?? 0));

        return view('admin.v2.products.index', [
            'products' => $products,
            'categories' => $categories,
            'operators' => $operators,
            'providers' => $providers,
            'filters' => $filters,
            'productKpi' => [
                'active_count' => Product::query()->where('is_active', true)->count(),
                'inactive_count' => Product::query()->where('is_active', false)->count(),
                'avg_fee_rupiah' => (int) round($averageAdminFeeCents / 100),
                'tier_count' => UserTier::query()->count(),
            ],
        ]);
    }

    /**
     * Show the V2 create product form.
     */
    public function create(): View
    {
        return view('admin.v2.products.create', $this->formOptions());
    }

    /**
     * Store a product using the shared domain service.
     */
    public function store(StoreProductRequest $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');
        $product = $this->productService->createProduct($request->validated(), $admin);

        return redirect()
            ->route('admin.v2.products.edit', $product)
            ->with('success', "Produk {$product->sku_code} berhasil ditambahkan.");
    }

    /**
     * Show the V2 edit product form.
     */
    public function edit(Product $product): View
    {
        $product->loadMissing(['category', 'operator', 'provider', 'supplierRoutes']);

        return view('admin.v2.products.edit', [
            ...$this->formOptions(),
            'product' => $product,
        ]);
    }

    /**
     * Update a product using the shared domain service.
     */
    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');
        $this->productService->updateProduct($product, $request->validated(), $admin);

        return redirect()
            ->route('admin.v2.products.edit', $product)
            ->with('success', "Informasi produk {$product->sku_code} berhasil diperbarui.");
    }

    /**
     * Delete a product using the shared domain service.
     */
    public function destroy(Product $product): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = request()->user('admin');
        $skuCode = $product->sku_code;
        $this->productService->deleteProduct($product, $admin);

        return redirect()
            ->route('admin.v2.products.index')
            ->with('success', "Produk {$skuCode} berhasil dihapus.");
    }

    /**
     * Toggle product availability and return JSON for the V2 catalog control.
     */
    public function toggleStatus(Product $product): JsonResponse|RedirectResponse
    {
        /** @var Admin $admin */
        $admin = request()->user('admin');
        $isActive = $this->productService->toggleProductStatus($product, $admin);

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'is_active' => $isActive,
                'message' => "Status {$product->sku_code} diubah menjadi ".($isActive ? 'Aktif' : 'Nonaktif'),
            ]);
        }

        return back()->with('success', "Status {$product->sku_code} berhasil diubah.");
    }

    /**
     * Freeze or unfreeze products in the selected catalog scope.
     */
    public function bulkStatus(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'is_active' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $count = $this->productService->bulkUpdateStatus($validated, $admin);
        $actionText = $validated['is_active'] ? 'diaktifkan' : 'dinonaktifkan (freeze)';

        return back()->with('success', "Sebanyak {$count} produk berhasil {$actionText}.");
    }

    /**
     * Sync a provider price list using the shared domain service.
     */
    public function syncPricelist(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider_id' => ['required', 'integer', 'exists:providers,id'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $provider = Provider::findOrFail($validated['provider_id']);
        $result = $this->productService->syncProviderPricelist($provider, $admin);
        $message = "Sinkronisasi supplier {$provider->name} selesai: {$result['synced_count']} SKU diperbarui, {$result['new_count']} SKU baru.";

        if ($result['warning_count'] > 0) {
            $message .= " {$result['warning_count']} produk perlu ditinjau karena margin tipis atau negatif.";
        }

        return back()->with('success', $message);
    }

    /**
     * Save multi-supplier routing through the shared domain service.
     */
    public function updateRoutes(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'routes' => ['required', 'array'],
            'routes.*.provider_id' => ['required', 'integer', 'exists:providers,id'],
            'routes.*.supplier_sku' => ['nullable', 'string', 'max:50'],
            'routes.*.cost_cents' => ['nullable', 'numeric'],
            'routes.*.cost_rupiah' => ['nullable', 'numeric', 'min:0'],
            'routes.*.priority' => ['required', 'integer', 'min:1', 'max:10'],
            'routes.*.is_active' => ['nullable'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $this->productService->updateSupplierRoutes($product, $validated['routes'], $admin);

        return redirect()
            ->route('admin.v2.products.edit', $product)
            ->with('success', "Rute supplier produk {$product->sku_code} berhasil diperbarui.");
    }

    /**
     * @return array{categories: Collection, operators: Collection, providers: Collection}
     */
    private function formOptions(): array
    {
        return [
            'categories' => ProductCategory::query()->orderBy('name')->get(),
            'operators' => Operator::query()->active()->orderBy('name')->get(),
            'providers' => Provider::query()->orderBy('name')->get(),
        ];
    }
}
