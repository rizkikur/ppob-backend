<?php

namespace App\Domain\Admin\Http\Controllers\Concerns;

use Illuminate\Support\Facades\Route;

trait ResolvesAdminView
{
    /**
     * Resolve V2 view when accessed via admin.v2.* routes, with safe fallback to V1.
     */
    protected function adminView(string $view): string
    {
        if (request()->routeIs('admin.v2.*') && str_starts_with($view, 'admin.')) {
            $v2View = 'admin.v2.'.substr($view, 6);
            if (view()->exists($v2View)) {
                return $v2View;
            }
        }

        return $view;
    }

    /**
     * Resolve V2 route name when accessed via admin.v2.* routes, with safe fallback to V1.
     */
    protected function adminRoute(string $routeName): string
    {
        if (request()->routeIs('admin.v2.*') && str_starts_with($routeName, 'admin.') && ! str_starts_with($routeName, 'admin.v2.')) {
            $v2Route = 'admin.v2.'.substr($routeName, 6);
            if (Route::has($v2Route)) {
                return $v2Route;
            }
        }

        return $routeName;
    }
}
