<?php

namespace App\Domain\Admin\Http\Controllers\V2\Provider;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Http\Requests\ForceOpenProviderCircuitRequest;
use App\Domain\Admin\Http\Requests\StoreProviderErrorMappingRequest;
use App\Domain\Admin\Http\Requests\StoreProviderRequest;
use App\Domain\Admin\Http\Requests\ToggleProviderStatusRequest;
use App\Domain\Admin\Http\Requests\UpdateProviderSecurityRequest;
use App\Domain\Admin\Http\Requests\UpdateProviderSettingsRequest;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Admin\Services\AdminProviderManagementService;
use App\Domain\Ppob\Services\ProviderErrorMappingService;
use App\Domain\Product\Models\Provider;
use App\Domain\Product\Models\ProviderErrorMapping;
use App\Domain\Product\Models\ProviderProduct;
use App\Domain\Shared\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminProviderController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminProviderManagementService $providerService
    ) {}

    public function create(): View
    {
        abort_unless(auth('admin')->user()->isSuperAdmin(), 403);

        return view($this->adminView('admin.providers.create'));
    }

    public function store(StoreProviderRequest $request): RedirectResponse
    {
        $provider = $this->providerService->createProvider($request->validated(), $request->user('admin'));

        return $this->providerPage($provider)->with('success', 'Supplier dibuat dalam keadaan nonaktif. Periksa konfigurasi sebelum mengaktifkannya.');
    }

    public function forceOpen(ForceOpenProviderCircuitRequest $request, Provider $provider): RedirectResponse
    {
        $this->providerService->forceOpenCircuitBreaker($provider, $request->user('admin'), $request->validated('reason'));

        return $this->providerPage($provider, 'security')->with('success', 'Circuit breaker dibuka. Pemulihan mengikuti cooldown gateway.');
    }

    public function updateSecurity(UpdateProviderSecurityRequest $request, Provider $provider): RedirectResponse
    {
        $this->providerService->updateCallbackSecurity(
            $provider,
            $request->user('admin'),
            $request->allowedIps(),
            $request->validated('webhook_secret'),
        );

        return $this->providerPage($provider, 'security')->with('success', 'Keamanan callback diperbarui.');
    }

    public function index(): View
    {
        return view($this->adminView('admin.providers.index'), [
            'providers' => $this->providerService->getProvidersWithCircuitStatus()->loadCount('upstreamProducts'),
            'incidentLogs' => $this->providerService->getProviderIncidentLogs(null, 8),
        ]);
    }

    public function show(Provider $provider): View
    {
        $provider->loadCount(['products', 'supplierRoutes', 'upstreamProducts']);
        $supportsPricelist = $this->supportsPricelist($provider);
        $provider->load('errorMappings');
        $upstreamProducts = $provider->upstreamProducts()
            ->orderBy('supplier_sku')
            ->paginate(25)
            ->withQueryString();

        $providerStatus = $this->providerService->getProvidersWithCircuitStatus()->firstWhere('id', $provider->id);
        $provider->circuit_state = $providerStatus?->circuit_state ?? 'closed';
        $provider->circuit_available = $providerStatus?->circuit_available ?? true;

        return view($this->adminView('admin.providers.show'), [
            'skuMappings' => $provider->supplierRoutes()->with('product:id,sku_code')->whereIn('supplier_sku', $upstreamProducts->pluck('supplier_sku'))->get()->groupBy('supplier_sku'),
            'provider' => $provider,
            'upstreamProducts' => $upstreamProducts,
            'supportsPricelist' => $supportsPricelist,
            'incidentLogs' => AdminAuditLog::query()->with('admin')->where('target_type', 'Provider')->where('target_id', $provider->id)->where('action', 'like', 'provider.%')->latest('id')->limit(12)->get(),
            'lastPing' => cache()->get("provider:{$provider->code}:last_ping"),
            'standardErrors' => ProviderErrorMappingService::getStandardErrorDefinitions(),
        ]);
    }

    public function update(UpdateProviderSettingsRequest $request, Provider $provider): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');
        $this->providerService->updateProviderSettings($provider, $request->validated(), $admin);

        return $this->providerPage($provider)->with('success', "Konfigurasi supplier {$provider->name} berhasil diperbarui.");
    }

    public function ping(Provider $provider): JsonResponse|RedirectResponse
    {
        $result = ['success' => false, 'message' => 'Pemeriksaan koneksi nyata belum tersedia untuk driver supplier ini.'];

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json($result);
        }

        return $this->providerPage($provider)->with(
            $result['success'] ? 'success' : 'error',
            $result['message']
        );
    }

    public function checkBalance(Provider $provider): JsonResponse|RedirectResponse
    {
        $result = $this->providerService->checkLiveProviderBalance($provider);

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json($result);
        }

        return $this->providerPage($provider)->with(
            $result['success'] ? 'success' : 'error',
            $result['success'] ? "Saldo {$provider->name}: {$result['balance_formatted']}" : $result['message']
        );
    }

    public function toggleStatus(ToggleProviderStatusRequest $request, Provider $provider): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');
        $isActive = (bool) $request->validated('is_active');
        $this->providerService->toggleProviderStatus($provider, $isActive, $admin, $request->validated('reason'));

        return $this->providerPage($provider)->with(
            'success',
            "Supplier {$provider->name} berhasil ".($isActive ? 'diaktifkan.' : 'dinonaktifkan.')
        );
    }

    public function updateCircuitBreakerConfig(Request $request, Provider $provider): RedirectResponse
    {
        $validated = $request->validate([
            'failure_threshold' => ['required', 'integer', 'min:1', 'max:50'],
            'cooldown_seconds' => ['required', 'integer', 'min:10', 'max:600'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $this->providerService->updateCircuitBreakerConfig($provider, $validated, $admin, $validated['reason'] ?? null);

        return $this->providerPage($provider)->with('success', 'Konfigurasi circuit breaker berhasil diperbarui.');
    }

    public function resetCircuitBreaker(Request $request, Provider $provider): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $this->providerService->resetCircuitBreaker($provider, $admin, $validated['reason']);

        return $this->providerPage($provider)->with('success', 'Circuit breaker berhasil direset.');
    }

    public function syncUpstreamProducts(Request $request, Provider $provider): JsonResponse|RedirectResponse
    {
        abort_unless($this->supportsPricelist($provider), 422, 'Provider ini belum memiliki driver pricelist yang didukung.');
        /** @var Admin $admin */
        $admin = $request->user('admin');
        $result = $this->providerService->syncUpstreamProducts($provider, $admin, false);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, ...$result]);
        }

        return $this->providerPage($provider)->with('success', "Katalog supplier disinkronkan: {$result['synced']} dari {$result['total']} produk.");
    }

    public function syncExistingUpstreamProducts(Request $request, Provider $provider): JsonResponse|RedirectResponse
    {
        abort_unless($this->supportsPricelist($provider), 422, 'Provider ini belum memiliki driver pricelist yang didukung.');
        /** @var Admin $admin */
        $admin = $request->user('admin');
        $result = $this->providerService->syncExistingUpstreamProducts($provider, $admin);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, ...$result]);
        }

        return $this->providerPage($provider)->with('success', "Harga dan status {$result['updated']} produk diperbarui.");
    }

    public function previewUpstreamProducts(Provider $provider): JsonResponse
    {
        abort_unless($this->supportsPricelist($provider), 422, 'Provider ini belum memiliki driver pricelist yang didukung.');

        return response()->json([
            'success' => true,
            'data' => $this->providerService->previewUpstreamProducts($provider),
        ]);
    }

    public function importSelectedProducts(Request $request, Provider $provider): JsonResponse|RedirectResponse
    {
        abort_unless($this->supportsPricelist($provider), 422, 'Provider ini belum memiliki driver pricelist yang didukung.');
        $validated = $request->validate([
            'selected_skus' => ['required', 'array', 'min:1'],
            'selected_skus.*' => ['required', 'string', 'max:100'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        try {
            $result = $this->providerService->importSelectedUpstreamProducts($provider, $validated['selected_skus'], $admin);
        } catch (BusinessException $exception) {
            if ($request->ajax() || $request->wantsJson()) {
                throw $exception;
            }

            return $this->providerPage($provider, 'products')->withErrors(['catalog' => $exception->getMessage()]);
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                ...$result,
                'message' => "{$result['imported']} produk supplier berhasil diimpor.",
            ]);
        }

        return $this->providerPage($provider)->with('success', "{$result['imported']} produk supplier berhasil diimpor.");
    }

    public function storeErrorMapping(StoreProviderErrorMappingRequest $request, Provider $provider): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');
        $this->providerService->storeErrorMapping($provider, $request->validated(), $admin);

        return $this->providerPage($provider, 'errors')->with('success', 'Pemetaan kode error berhasil disimpan.');
    }

    public function destroyErrorMapping(Provider $provider, ProviderErrorMapping $mapping): RedirectResponse
    {
        abort_unless($mapping->provider_id === $provider->id, 404);

        /** @var Admin $admin */
        $admin = request()->user('admin');
        $this->providerService->deleteErrorMapping($provider, $mapping, $admin);

        return $this->providerPage($provider, 'errors')->with('success', 'Pemetaan kode error berhasil dihapus.');
    }

    public function storeProduct(Request $request, Provider $provider): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_sku' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'category_name' => ['nullable', 'string', 'max:50'],
            'cost' => ['required', 'numeric', 'min:0'],
            'status' => ['required', 'string', 'in:active,inactive,empty,maintenance'],
            'inquiry_url' => ['nullable', 'string', 'max:255'],
            'payment_url' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $this->providerService->storeProviderProduct($provider, $validated, $admin);

        return $this->providerPage($provider, 'products')->with('success', "Produk {$validated['supplier_sku']} berhasil disimpan.");
    }

    public function updateProduct(Request $request, Provider $provider, ProviderProduct $product): RedirectResponse
    {
        abort_unless($product->provider_id === $provider->id, 404);
        $validated = $request->validate([
            'supplier_sku' => ['sometimes', 'required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'category_name' => ['nullable', 'string', 'max:50'],
            'cost' => ['required', 'numeric', 'min:0'],
            'status' => ['required', 'string', 'in:active,inactive,empty,maintenance'],
            'inquiry_url' => ['nullable', 'string', 'max:255'],
            'payment_url' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $this->providerService->updateProviderProduct($provider, $product, $validated, $admin);

        return $this->providerPage($provider, 'products')->with('success', 'Produk supplier berhasil diperbarui.');
    }

    public function destroyProduct(Provider $provider, ProviderProduct $product): RedirectResponse
    {
        abort_unless($product->provider_id === $provider->id, 404);

        /** @var Admin $admin */
        $admin = request()->user('admin');
        $sku = $product->supplier_sku;
        $this->providerService->deleteProviderProduct($provider, $product, $admin);

        return $this->providerPage($provider, 'products')->with('success', "Produk {$sku} berhasil dihapus.");
    }

    private function supportsPricelist(Provider $provider): bool
    {
        $driverClass = $provider->driver;
        if ($driverClass && ! str_contains($driverClass, '\\')) {
            $driverClass = 'App\\Domain\\Ppob\\Drivers\\'.$driverClass;
        }

        return $driverClass !== null && class_exists($driverClass) && method_exists($driverClass, 'getPricelist');
    }

    private function providerPage(Provider $provider, ?string $tab = null): RedirectResponse
    {
        $parameters = $tab ? ['provider' => $provider, 'tab' => $tab] : ['provider' => $provider];

        return redirect()->route($this->adminRoute('admin.providers.show'), $parameters);
    }
}
