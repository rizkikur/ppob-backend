<?php

namespace App\Domain\Admin\Services;

use App\Domain\Product\Models\Provider;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class QueueHealthService
{
    private const INCIDENTS = 'queue_health_incidents';

    public const BACKLOG_SECONDS = 30;

    public const OUTBOX_SECONDS = 60;

    public function snapshot(string $connection, array $queues, bool $includeFailures = false): array
    {
        $at = now();
        $supported = in_array(config("queue.connections.{$connection}.driver"), ['database', 'redis'], true);
        try {
            $outbox = DB::table('transaction_dispatch_outbox')->select('queue')
                ->whereNull('published_at')
                ->selectRaw('COUNT(*) as total, MIN(created_at) as oldest')
                ->groupBy('queue')->get()->keyBy('queue');
        } catch (QueryException $exception) {
            report($exception);
            $outbox = null;
        }

        $openQueues = DB::table(self::INCIDENTS)->where('connection', $connection)
            ->whereNull('resolved_at')->distinct()->pluck('queue')->all();
        $queues = array_unique([
            ...$queues, 'transactions', config("queue.connections.{$connection}.queue", 'default'),
            ...($outbox?->keys()->all() ?? []), ...$openQueues,
        ]);
        $failures = $includeFailures ? $this->failedCounts($connection, $queues, $at) : null;
        $metrics = [];
        $queueConnection = $supported ? Queue::connection($connection) : null;
        $unavailable = false;

        foreach ($queues as $queue) {
            $pending = $reserved = $age = null;
            if ($supported && ! $unavailable) {
                try {
                    $pending = (int) $queueConnection->pendingSize($queue);
                    $reserved = (int) $queueConnection->reservedSize($queue);
                    $oldest = $pending > 0 ? $queueConnection->creationTimeOfOldestPendingJob($queue) : null;
                    $age = $oldest === null ? null : max(0, $at->timestamp - (int) $oldest);
                } catch (\Exception $exception) {
                    report($exception);
                    $unavailable = true;
                    $pending = $reserved = null;
                }
            }

            $outboxRow = $outbox?->get($queue);
            $outboxAge = $outboxRow ? max(0, $at->timestamp - Carbon::parse($outboxRow->oldest)->timestamp) : null;
            $metrics[$queue] = [
                'pending' => $pending,
                'reserved' => $reserved,
                'oldestSeconds' => $age,
                'failed' => $failures === null ? null : (int) ($failures[$queue] ?? 0),
                'outbox' => $outbox === null ? null : (int) ($outboxRow->total ?? 0),
                'outboxSeconds' => $outboxAge,
                'unavailable' => $supported ? $unavailable : null,
                'saturated' => null,
                'poolReserved' => null,
            ];
        }

        return $metrics;
    }

    public function sampleForScheduler(): void
    {
        $connection = config('queue.default');
        $queues = Provider::query()->pluck('queue_name')->map(fn ($queue) => $queue ?: 'transactions')->all();
        $this->record($connection, $this->snapshot($connection, $queues));
    }

    public function record(string $connection, array $metrics): void
    {
        $at = now();
        $open = DB::table(self::INCIDENTS)->where('connection', $connection)
            ->whereNull('resolved_at')->pluck('id', 'open_key');

        foreach ($metrics as $queue => $row) {
            $conditions = [
                'unavailable' => $row['unavailable'],
                'backlog' => $row['pending'] === 0 ? false : ($row['oldestSeconds'] === null ? null : $row['oldestSeconds'] >= self::BACKLOG_SECONDS),
                'outbox' => $row['outbox'] === null ? null : ($row['outboxSeconds'] ?? 0) >= self::OUTBOX_SECONDS,
                'saturated' => $row['pending'] === 0 ? false : $row['saturated'],
            ];

            foreach ($conditions as $kind => $active) {
                $key = hash('sha256', json_encode([$connection, $queue, $kind]));
                if ($active === true && ! $open->has($key)) {
                    DB::table(self::INCIDENTS)->insertOrIgnore([
                        'connection' => $connection,
                        'queue' => $queue,
                        'kind' => $kind,
                        'open_key' => $key,
                        'detected_at' => $at,
                        'pending' => $row['pending'],
                        'reserved' => $row['reserved'],
                        'pool_reserved' => $row['poolReserved'],
                        'oldest_seconds' => $row['oldestSeconds'],
                        'outbox' => $row['outbox'],
                        'outbox_seconds' => $row['outboxSeconds'],
                    ]);
                } elseif ($active === false && $open->has($key)) {
                    DB::table(self::INCIDENTS)->where('id', $open[$key])->whereNull('resolved_at')
                        ->update(['open_key' => null, 'resolved_at' => $at]);
                }
            }
        }
    }

    public function recent(string $connection): Collection
    {
        return DB::table(self::INCIDENTS)->where('connection', $connection)
            ->latest('id')->limit(15)->get();
    }

    public function prune(): int
    {
        return DB::table(self::INCIDENTS)->where('resolved_at', '<', now()->subDays(30))->delete();
    }

    private function failedCounts(string $connection, array $queues, Carbon $at): ?array
    {
        $failed = config('queue.failed');
        if (! in_array($failed['driver'] ?? null, ['database', 'database-uuids'], true)) {
            return null;
        }

        try {
            return DB::connection($failed['database'])->table($failed['table'])
                ->where('connection', $connection)->whereIn('queue', $queues)
                ->where('failed_at', '>=', $at->copy()->subDay())
                ->select('queue')->selectRaw('COUNT(*) as total')->groupBy('queue')
                ->pluck('total', 'queue')->all();
        } catch (QueryException $exception) {
            report($exception);

            return null;
        }
    }
}
