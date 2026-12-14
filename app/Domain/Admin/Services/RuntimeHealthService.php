<?php

namespace App\Domain\Admin\Services;

use App\Domain\Product\Models\Provider;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

class RuntimeHealthService
{
    public function __construct(private readonly QueueHealthService $queueHealth) {}

    public function snapshot(int $port): array
    {
        $profile = app()->environment('local') && PHP_OS_FAMILY === 'Windows' && PHP_SAPI === 'cli-server'
            && in_array($port, [8000, 8001], true) ? $port : null;
        $processes = $profile === null ? null : $this->windowsProcesses($profile);
        $workers = collect($processes ?? [])->where('role', 'worker');
        $providers = Provider::query()->orderBy('priority')->orderBy('name')
            ->get(['name', 'queue_name', 'max_workers', 'is_active']);
        $connection = $profile === null ? config('queue.default') : 'database';
        $queueNames = $providers->map(fn (Provider $provider) => $provider->queue_name ?: 'transactions');
        $workerQueues = $workers->pluck('queues')->flatten()->unique()->all();
        $queueMetrics = $this->queueHealth->snapshot($connection, [...$queueNames->all(), ...$workerQueues], includeFailures: true);
        if ($workers->count() === 1) {
            $workerMetrics = array_intersect_key($queueMetrics, array_flip($workerQueues));
            $reservations = array_column($workerMetrics, 'reserved');
            if (! in_array(null, $reservations, true)) {
                $poolReserved = array_sum($reservations);
                foreach ($workerQueues as $queue) {
                    $queueMetrics[$queue]['saturated'] = $queueMetrics[$queue]['pending'] > 0 && $poolReserved > 0;
                    $queueMetrics[$queue]['poolReserved'] = $poolReserved;
                }
            }
        }
        if (app()->environment('local')) {
            $this->queueHealth->record($connection, $queueMetrics);
        }
        $suppliersPerQueue = $queueNames->countBy();
        $activeQueues = $providers->where('is_active', true)
            ->map(fn (Provider $provider) => $provider->queue_name ?: 'transactions')->all();
        $supplierWorkers = $workers->filter(fn (array $worker) => array_intersect($worker['queues'], $activeQueues) !== []);

        $queueStatus = function (string $queue) use ($processes, $workers, $queueMetrics, $suppliersPerQueue): array {
            $eligibleWorkers = $workers->filter(fn (array $worker) => in_array($queue, $worker['queues'], true));
            $sharedWorkers = $eligibleWorkers->filter(fn (array $worker) => count($worker['queues']) > 1
                || ($suppliersPerQueue[$queue] ?? 0) > 1);

            return [
                'queue' => $queue,
                'workers' => $processes === null ? null : $eligibleWorkers->count(),
                'sharedWorkers' => $sharedWorkers->count(),
            ] + $queueMetrics[$queue];
        };
        $suppliers = $providers->map(fn (Provider $provider) => [
            'name' => $provider->name,
            'active' => $provider->is_active,
            'maxWorkers' => $provider->max_workers,
        ] + $queueStatus($provider->queue_name ?: 'transactions'));
        $otherQueues = collect(array_keys($queueMetrics))->diff($queueNames)->map(fn (string $queue) => [
            'name' => match ($queue) {
                'default' => 'Job umum & callback',
                'transactions' => 'Transaksi umum',
                default => $queue,
            },
            'active' => null,
            'maxWorkers' => null,
        ] + $queueStatus($queue));

        return [
            'profile' => $profile,
            'sampledAt' => now(),
            'processes' => $processes,
            'workerCount' => $processes === null ? null : $workers->count(),
            'supplierWorkerCount' => $processes === null ? null : $supplierWorkers->count(),
            'configuredMaxWorkers' => $providers->where('is_active', true)->sum('max_workers'),
            'suppliers' => $suppliers,
            'otherQueues' => $otherQueues,
            'incidents' => $this->queueHealth->recent($connection),
            'auditOnDashboard' => app()->environment('local'),
        ];
    }

    private function windowsProcesses(int $port): ?array
    {
        $httpPid = (int) getmypid();
        $statePath = storage_path("app/qa-runtime/launcher-worker-{$port}.json");
        $contents = is_file($statePath) ? @file_get_contents($statePath) : false;
        $state = $contents === false ? [] : json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $contents), true);
        $workerPid = (int) ($state['Id'] ?? 0);
        $workerStarted = filter_var($state['Started'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        // Older launchers reported only the PID and start time.
        $workerQueues = is_array($state['Queues'] ?? null) ? $state['Queues'] : ($port === 8000
            ? ['supplier_mlink', 'supplier_sandbox', 'transactions', 'default']
            : ['supplier_sandbox', 'transactions', 'default']);

        $command = '$httpId = '.$httpPid."\n".'$workerId = '.$workerPid."\n".'$workerStarted = '.$workerStarted."\n".<<<'POWERSHELL'
            $ErrorActionPreference = 'Stop'
            $targets = @(@{ role = 'http'; process = Get-Process -Id $httpId })
            if ($workerId -gt 0 -and $workerId -ne $httpId) {
                $worker = Get-Process -Id $workerId -ErrorAction SilentlyContinue
                if ($worker -and $worker.ProcessName -eq 'php' -and $worker.StartTime.ToUniversalTime().Ticks -eq $workerStarted) {
                    $targets += @{ role = 'worker'; process = $worker }
                }
            }
            $rows = @(foreach ($target in $targets) {
                $current = $target.process
                @{
                    role = $target.role
                    pid = $current.Id
                    started = $current.StartTime.ToUniversalTime().Ticks.ToString()
                    memoryMiB = [math]::Round($current.WorkingSet64 / 1MB, 1)
                    cpuSeconds = $current.CPU
                }
            })
            ConvertTo-Json -InputObject $rows -Compress
            POWERSHELL;

        $process = new Process([
            'powershell.exe', '-NoProfile', '-NonInteractive', '-EncodedCommand',
            base64_encode(mb_convert_encoding($command, 'UTF-16LE', 'UTF-8')),
        ], timeout: 4);

        try {
            $process->run();
        } catch (ExceptionInterface) {
            return null;
        }

        $rows = $process->isSuccessful() ? json_decode($process->getOutput(), true) : null;
        if (! is_array($rows) || $rows === []) {
            return null;
        }

        $sampledAt = microtime(true);

        return array_map(static function (array $row) use ($sampledAt, $workerQueues, $port): array {
            $key = "admin:runtime-health:{$port}:{$row['pid']}:{$row['started']}";
            $previous = Cache::get($key);
            $cpuPercent = $previous['cpuPercent'] ?? null;
            $elapsed = $sampledAt - ($previous['time'] ?? $sampledAt);
            if ($previous === null || $elapsed >= 1) {
                $cpuPercent = $previous === null ? null : round(max(0, ($row['cpuSeconds'] - $previous['cpuSeconds']) * 100 / $elapsed), 1);
                Cache::put($key, ['time' => $sampledAt, 'cpuSeconds' => $row['cpuSeconds'], 'cpuPercent' => $cpuPercent], 120);
            }

            return [
                'role' => $row['role'],
                'pid' => $row['pid'],
                'memoryMiB' => $row['memoryMiB'],
                'cpuPercent' => $cpuPercent,
                'queues' => $row['role'] === 'worker' ? $workerQueues : [],
            ];
        }, $rows);
    }
}
