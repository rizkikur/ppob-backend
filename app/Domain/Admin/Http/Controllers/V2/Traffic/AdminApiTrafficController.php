<?php

namespace App\Domain\Admin\Http\Controllers\V2\Traffic;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Services\AdminApiTrafficService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminApiTrafficController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminApiTrafficService $trafficService
    ) {}

    /**
     * Display a listing of API traffic logs with filters and real-time metrics.
     */
    public function index(Request $request): View
    {
        $filters = [
            'search' => $request->input('search'),
            'status_category' => $request->input('status_category'),
            'http_status' => $request->input('http_status'),
            'method' => $request->input('method'),
            'client_type' => $request->input('client_type'),
            'from_date' => $request->input('from_date', now()->format('Y-m-d')),
            'to_date' => $request->input('to_date', now()->format('Y-m-d')),
        ];

        $logs = $this->trafficService->getPaginatedLogs($filters, (int) $request->input('per_page', 25));

        if ($request->ajax() || $request->header('X-Live-Refresh') === '1') {
            return view($this->adminView('admin.traffic.components._traffic_table'), compact('logs'));
        }

        $metrics = $this->trafficService->getSummaryMetrics($filters);
        $hourlyDistribution = $this->trafficService->getHourlyTrafficDistribution();

        return view($this->adminView('admin.traffic.index'), compact('metrics', 'hourlyDistribution', 'logs', 'filters'));
    }

    /**
     * Display the specified API traffic log detail (JSON modal or standalone inspection).
     */
    public function show(Request $request, int $id): JsonResponse|View
    {
        $log = $this->trafficService->getLog($id);

        if (! $log) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['message' => 'Traffic log not found.'], 404);
            }
            abort(404, 'Traffic log not found.');
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $log->id,
                    'request_id' => $log->request_id,
                    'client_type' => $log->client_type,
                    'client_id' => $log->client_id,
                    'client_name' => $log->client_name,
                    'ip_address' => $log->ip_address,
                    'user_agent' => $log->user_agent,
                    'method' => $log->method,
                    'endpoint' => $log->endpoint,
                    'route_name' => $log->route_name,
                    'http_status' => $log->http_status,
                    'response_time_ms' => $log->response_time_ms,
                    'request_headers' => $log->request_headers,
                    'request_body' => $log->request_body,
                    'response_headers' => $log->response_headers,
                    'response_body' => $log->response_body,
                    'error_message' => $log->error_message,
                    'created_at' => $log->created_at?->format('Y-m-d H:i:s'),
                ],
            ]);
        }

        return view('admin.traffic.show', compact('log'));
    }
}
