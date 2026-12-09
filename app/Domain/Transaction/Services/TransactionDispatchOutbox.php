<?php

namespace App\Domain\Transaction\Services;

use App\Domain\Transaction\Jobs\ProcessTransactionJob;
use App\Domain\Transaction\Models\Transaction;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class TransactionDispatchOutbox
{
    private const TABLE = 'transaction_dispatch_outbox';

    private const LEASE_SECONDS = 60;

    private const WORKER_CLAIM_RETRY_SECONDS = [300, 600, 1200, 1800];

    public function record(Transaction $transaction, string $queue): void
    {
        $transactionId = (int) $transaction->getKey();
        $now = now();

        DB::table(self::TABLE)->insert([
            'transaction_id' => $transactionId,
            'queue' => $queue,
            'created_at' => $now,
            'available_at' => $now,
        ]);

        DB::afterCommit(fn () => $this->publish($transactionId));
    }

    public function acknowledgeWorkerClaim(int $transactionId): void
    {
        DB::table(self::TABLE)->where('transaction_id', $transactionId)->delete();
    }

    /** @return array{completed: int, deferred: bool} */
    public function publishDue(int $limit): array
    {
        $transactionIds = DB::table(self::TABLE)
            ->where('available_at', '<=', now())
            ->orderBy('available_at')
            ->orderBy('transaction_id')
            ->limit($limit)
            ->pluck('transaction_id');
        $completed = 0;

        foreach ($transactionIds as $transactionId) {
            $published = $this->publish((int) $transactionId);
            if ($published === false) {
                return ['completed' => $completed, 'deferred' => true];
            }
            if ($published === true) {
                $completed++;
            }
        }

        return ['completed' => $completed, 'deferred' => false];
    }

    /**
     * Retain broker-acknowledged deliveries until a worker claims the order.
     * If a retry delivers a duplicate job, only one worker can claim the order.
     */
    private function publish(int $transactionId): ?bool
    {
        try {
            $claimToken = (string) Str::uuid();
            $now = now();
            $entry = DB::table(self::TABLE)->where('transaction_id', $transactionId);
            $claimed = (clone $entry)->where('available_at', '<=', $now)->update([
                'claim_token' => $claimToken,
                'available_at' => $now->copy()->addSeconds(self::LEASE_SECONDS),
            ]);
            if ($claimed === 0) {
                return null;
            }

            $claim = $entry->where('claim_token', $claimToken);
            $delivery = $claim->first(['queue', 'publish_count']);
            if ($delivery === null) {
                return null;
            }

            $transaction = Transaction::query()->whereKey($transactionId)
                ->where('status', Transaction::STATUS_PENDING)->first();
            if ($transaction === null) {
                $claim->delete();

                return true;
            }

            Bus::dispatch((new ProcessTransactionJob($transaction))->onQueue($delivery->queue));

            $publishedAt = now();
            $retryStep = min((int) $delivery->publish_count, count(self::WORKER_CLAIM_RETRY_SECONDS) - 1);
            $claim->update([
                'published_at' => $publishedAt,
                'publish_count' => (int) $delivery->publish_count + 1,
                'available_at' => $publishedAt->copy()->addSeconds(self::WORKER_CLAIM_RETRY_SECONDS[$retryStep]),
                'claim_token' => null,
            ]);

            return true;
        } catch (Throwable $exception) {
            Log::warning('Transaction job remains in the dispatch outbox', [
                'transaction_id' => $transactionId,
                'exception' => $exception::class,
            ]);

            return false;
        }
    }
}
