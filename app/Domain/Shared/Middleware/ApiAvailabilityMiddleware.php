<?php

namespace App\Domain\Shared\Middleware;

use App\Domain\Admin\Services\ApiAvailabilityControlService;
use App\Domain\Shared\Http\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiAvailabilityMiddleware
{
    public function __construct(private readonly ApiAvailabilityControlService $controls) {}

    public function handle(Request $request, Closure $next): Response
    {
        foreach ($this->controls->applicableControls($request->path()) as $key) {
            if (! $this->controls->isEnabled($key)) {
                return ApiResponse::error(
                    'API_MAINTENANCE',
                    (string) config('api_controls.maintenance_message'),
                    Response::HTTP_SERVICE_UNAVAILABLE,
                    ['control' => $key],
                )->header('Retry-After', '60');
            }
        }

        return $next($request);
    }
}
