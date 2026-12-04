<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\ApiTrafficLog;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class AdminApiTrafficService
{
    /**
     * Get summary KPI statistics.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getSummaryMetrics(array $filters = []): array
    {
        $query = ApiTrafficLog::query()->filter($filters);

        $totalRequests = (clone $query)->count();

        if ($totalRequests === 0) {
            return [
                'total_requests' => 0,
                'success_count' => 0,
                'client_error_count' => 0,
                'server_error_count' => 0,
                'success_rate' => 100.0,
                'avg_response_time' => 0,
                'p95_response_time' => 0,
                'unique_ips' => 0,
            ];
        }

        $statusCounts = (clone $query)
            ->selectRaw('
                SUM(CASE WHEN http_status >= 200 AND http_status < 300 THEN 1 ELSE 0 END) as success_count,
                SUM(CASE WHEN http_status >= 400 AND http_status < 500 THEN 1 ELSE 0 END) as client_error_count,
                SUM(CASE WHEN http_status >= 500 THEN 1 ELSE 0 END) as server_error_count,
                AVG(response_time_ms) as avg_response_time,
                COUNT(DISTINCT ip_address) as unique_ips
            ')
            ->first();

        $successCount = (int) ($statusCounts->success_count ?? 0);
        $clientErrorCount = (int) ($statusCounts->client_error_count ?? 0);
        $serverErrorCount = (int) ($statusCounts->server_error_count ?? 0);
        $avgResponseTime = round((float) ($statusCounts->avg_response_time ?? 0), 1);
        $uniqueIps = (int) ($statusCounts->unique_ips ?? 0);

        $successRate = $totalRequests > 0
            ? round(($successCount / $totalRequests) * 100, 1)
            : 100.0;

        // Approximate p95 response time (taking top 5% threshold)
        $p95Offset = max(0, (int) floor($totalRequests * 0.95) - 1);
        $p95 = (clone $query)
            ->orderBy('response_time_ms', 'asc')
            ->offset($p95Offset)
            ->limit(1)
            ->value('response_time_ms') ?? 0;

        return [
            'total_requests' => $totalRequests,
            'success_count' => $successCount,
            'client_error_count' => $clientErrorCount,
            'server_error_count' => $serverErrorCount,
            'success_rate' => $successRate,
            'avg_response_time' => $avgResponseTime,
            'p95_response_time' => (int) $p95,
            'unique_ips' => $uniqueIps,
        ];
    }

    /**
     * Get hourly traffic distribution over the last 24 hours.
     *
     * @return array<int, array{hour: string, total: int, errors: int}>
     */
    public function getHourlyTrafficDistribution(): array
    {
        $since = Carbon::now()->subHours(24);
        $query = ApiTrafficLog::query();
        $hourExpression = $query->getConnection()->getDriverName() === 'pgsql'
            ? "to_char(created_at, 'YYYY-MM-DD HH24:00')"
            : "strftime('%Y-%m-%d %H:00', created_at)";

        $records = $query
            ->where('created_at', '>=', $since)
            ->selectRaw("
                {$hourExpression} as hour_bucket,
                COUNT(*) as total,
                SUM(CASE WHEN http_status >= 400 THEN 1 ELSE 0 END) as errors
            ")
            ->groupBy('hour_bucket')
            ->orderBy('hour_bucket', 'asc')
            ->get()
            ->keyBy('hour_bucket');

        $chartData = [];
        for ($i = 23; $i >= 0; $i--) {
            $bucketKey = Carbon::now()->subHours($i)->format('Y-m-d H:00');
            $label = Carbon::now()->subHours($i)->format('H:00');

            $row = $records->get($bucketKey);
            $chartData[] = [
                'hour' => $label,
                'total' => (int) ($row->total ?? 0),
                'errors' => (int) ($row->errors ?? 0),
            ];
        }

        return $chartData;
    }

    /**
     * Build filtered query for API traffic logs (reused by UI & async export).
     *
     * @param  array<string, mixed>  $filters
     */
    public function buildLogsQuery(array $filters = []): Builder
    {
        return ApiTrafficLog::query()
            ->filter($filters)
            ->orderByDesc('id');
    }

    /**
     * Get paginated logs list.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getPaginatedLogs(array $filters = [], int $perPage = 25): Paginator
    {
        return $this->buildLogsQuery($filters)
            ->simplePaginate($perPage)
            ->withQueryString();
    }

    /**
     * Get single log detail.
     */
    public function getLog(int $id): ?ApiTrafficLog
    {
        return ApiTrafficLog::find($id);
    }
}
