<?php

namespace App\Domain\Admin\Http\Controllers\V2\Promo;

use App\Domain\Admin\Http\Requests\StorePromoRequest;
use App\Domain\Admin\Http\Requests\UpdatePromoRequest;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Services\AdminPromoManagementService;
use App\Domain\Auth\Models\UserTier;
use App\Domain\Product\Models\ProductCategory;
use App\Domain\Promo\Models\Promo;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminPromoController extends Controller
{
    public function __construct(
        protected AdminPromoManagementService $promoService
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'type', 'status', 'category_id']);
        $promos = $this->promoService->filterPromos($filters, 10);

        if ($request->ajax() || $request->header('X-Live-Refresh') === '1') {
            return view('admin.v2.promo.components._promo_table', [
                'promos' => $promos,
            ]);
        }

        $kpi = $this->promoService->getKpiSummary();
        $categories = ProductCategory::query()->orderBy('name')->get(['id', 'name']);

        return view('admin.v2.promo.index', [
            'promos' => $promos,
            'kpi' => $kpi,
            'categories' => $categories,
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('admin.v2.promo.create', $this->formOptions());
    }

    public function store(StorePromoRequest $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');
        $promo = $this->promoService->createPromo($request->validated(), $admin);

        return redirect()
            ->route('admin.v2.promo.show', $promo)
            ->with('success', "Kampanye promo {$promo->code} berhasil dibuat.");
    }

    public function show(Promo $promo): View
    {
        $promo->loadMissing(['category:id,name', 'userTier:id,name,label', 'creator:id,name', 'updater:id,name']);

        $usages = $promo->usages()
            ->with(['user:id,name,phone', 'transaction:id,reference_no,customer_number,sell_price_cents,status'])
            ->latest('id')
            ->simplePaginate(15)
            ->withQueryString();

        return view('admin.v2.promo.show', [
            'promo' => $promo,
            'usages' => $usages,
        ]);
    }

    public function edit(Promo $promo): View
    {
        return view('admin.v2.promo.edit', [
            ...$this->formOptions(),
            'promo' => $promo,
        ]);
    }

    public function update(UpdatePromoRequest $request, Promo $promo): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');
        $this->promoService->updatePromo($promo, $request->validated(), $admin);

        return redirect()
            ->route('admin.v2.promo.show', $promo)
            ->with('success', "Kampanye promo {$promo->code} berhasil diperbarui.");
    }

    public function toggleStatus(Request $request, Promo $promo): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $newStatus = $this->promoService->toggleStatus($promo, $admin, $data['reason'] ?? null);
        $label = $newStatus ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->back()
            ->with('success', "Promo {$promo->code} berhasil {$label}.");
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->only(['q', 'type', 'status', 'category_id']);

        return $this->promoService->exportPromosCsv($filters);
    }

    private function formOptions(): array
    {
        return [
            'categories' => ProductCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'tiers' => UserTier::query()->orderBy('id')->get(['id', 'name', 'label']),
        ];
    }
}
