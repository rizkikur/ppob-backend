<?php

namespace App\Domain\Transaction\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('ppob:partitions:ensure')]
#[Description('Siapkan partisi transaksi PostgreSQL untuk bulan ini dan tiga bulan berikutnya')]
class EnsureTransactionPartitionsCommand extends Command
{
    public function handle(): int
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->info('Pembuatan partisi transaksi hanya berlaku untuk PostgreSQL.');

            return self::SUCCESS;
        }

        DB::transaction(function (): void {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('fillbill.transactions.partitions'))");

            $month = CarbonImmutable::parse(DB::scalar('SELECT CURRENT_DATE'))->startOfMonth();

            for ($offset = 0; $offset <= 3; $offset++) {
                $start = $month->addMonths($offset);
                $name = 'transactions_'.$start->format('Y_m');
                $attached = DB::selectOne(
                    "SELECT 1 FROM pg_inherits WHERE inhparent = 'transactions'::regclass AND inhrelid = to_regclass(?)",
                    [$name],
                );

                if ($attached !== null) {
                    continue;
                }

                $from = $start->toDateString();
                $to = $start->addMonth()->toDateString();
                DB::statement("CREATE TABLE {$name} PARTITION OF transactions FOR VALUES FROM ('{$from}') TO ('{$to}')");
            }
        });

        $this->info('Partisi transaksi untuk bulan ini dan tiga bulan berikutnya tersedia.');

        return self::SUCCESS;
    }
}
