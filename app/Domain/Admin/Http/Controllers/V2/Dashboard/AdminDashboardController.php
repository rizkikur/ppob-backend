<?php

namespace App\Domain\Admin\Http\Controllers\V2\Dashboard;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Services\AdminDashboardService;
use App\Domain\Admin\Services\RuntimeHealthService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminDashboardController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminDashboardService $dashboardService
    ) {}

    /**
     * Render the admin monitoring dashboard.
     */
    public function index(Request $request): View
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        $metrics = $this->dashboardService->getSummaryMetrics($admin->role);
        $providers = $this->dashboardService->getProviderHealthSummary();
        $chartData = $this->dashboardService->getHourlyTrend24Hours();

        return view($this->adminView('admin.dashboard.index'), [
            'admin' => $admin,
            'metrics' => $metrics,
            'providers' => $providers,
            'chartData' => $chartData,
        ]);
    }

    public function runtimeHealth(Request $request, RuntimeHealthService $health): Response
    {
        return response()->view($this->adminView('admin.dashboard._runtime_health'), [
            'health' => $health->snapshot((int) $request->server('SERVER_PORT')),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Realtime JSON metrics endpoint for Alpine.js polling.
     */
    public function metrics(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        $metrics = $this->dashboardService->getSummaryMetrics($admin->role);
        $providers = $this->dashboardService->getProviderHealthSummary();

        return response()->json([
            'success' => true,
            'timestamp' => now()->toIso8601String(),
            'metrics' => $metrics,
            'providers' => $providers,
        ]);
    }

    /**
     * Server-Sent Events (SSE) stream for real-time dashboard updates without polling.
     */
    public function stream(Request $request): StreamedResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        // Di Windows dengan PHP CLI dev server (single-process), stream tidak boleh menahan loop 25 detik
        // agar tidak memblokir request navigasi menu lain & mobile API.
        $isCliServerWindows = (php_sapi_name() === 'cli-server' && PHP_OS_FAMILY === 'Windows');
        $maxDuration = $isCliServerWindows ? 1 : max(1, min(60, (int) $request->query('duration', 25)));
        $role = $admin->role;

        // Tutup lock session PHP segera agar request lain (klik menu, AJAX, mobile API) tidak tertahan
        if ($request->hasSession()) {
            $request->session()->save();
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $response = new StreamedResponse(function () use ($role, $maxDuration, $isCliServerWindows) {
            if (PHP_SAPI !== 'cli' && ob_get_level() > 0) {
                ob_end_clean();
            }

            // Beri tahu EventSource browser untuk auto-reconnect setelah 3 detik
            if ($isCliServerWindows) {
                echo "retry: 3000\n\n";
            }

            $lastSeq = (int) Cache::get('sse:event:seq', 0);
            $startTime = time();
            $lastPing = time();

            // Kirim state awal
            $initialMetrics = $this->dashboardService->getSummaryMetrics($role);
            $initialProviders = $this->dashboardService->getProviderHealthSummary();

            echo "event: initial\n";
            echo 'data: '.json_encode([
                'timestamp' => now()->toIso8601String(),
                'metrics' => $initialMetrics,
                'providers' => $initialProviders,
            ])."\n\n";

            if (function_exists('flush')) {
                flush();
            }

            while (time() - $startTime < $maxDuration) {
                if (connection_aborted()) {
                    break;
                }

                $currentSeq = (int) Cache::get('sse:event:seq', 0);
                if ($currentSeq > $lastSeq) {
                    $lastSeq = $currentSeq;
                    $latestEvent = Cache::get('sse:event:latest');

                    // Bersihkan cache dashboard agar angka ringkasan ter-update
                    $this->dashboardService->clearDashboardCache();
                    $freshMetrics = $this->dashboardService->getSummaryMetrics($role);
                    $freshProviders = $this->dashboardService->getProviderHealthSummary();

                    echo "event: update\n";
                    echo 'data: '.json_encode([
                        'timestamp' => now()->toIso8601String(),
                        'metrics' => $freshMetrics,
                        'providers' => $freshProviders,
                        'trigger_event' => $latestEvent,
                    ])."\n\n";

                    if (function_exists('flush')) {
                        flush();
                    }
                }

                // Heartbeat ping setiap 10 detik agar koneksi tetap hidup
                if (time() - $lastPing >= 10) {
                    echo "event: ping\n";
                    echo 'data: {"time":'.time()."}\n\n";
                    if (function_exists('flush')) {
                        flush();
                    }
                    $lastPing = time();
                }

                usleep(250000); // 0.25 detik
            }
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache, no-transform');
        $response->headers->set('Connection', 'keep-alive');
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }
}
