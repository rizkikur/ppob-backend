<?php

namespace App\Domain\Admin\View\Composers;

use App\Domain\Admin\Services\AdminSummaryService;
use Illuminate\View\View;

class ProductsV2Composer
{
    public function __construct(
        protected AdminSummaryService $summaryService
    ) {}

    /**
     * Inject Stitch V2 product catalog KPI metrics without altering V1 controller flow.
     */
    public function compose(View $view): void
    {
        if (! $view->offsetExists('productKpi')) {
            $view->with('productKpi', $this->summaryService->getProductKpi());
        }
    }
}
