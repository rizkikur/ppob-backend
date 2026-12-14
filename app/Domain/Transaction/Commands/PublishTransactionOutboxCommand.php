<?php

namespace App\Domain\Transaction\Commands;

use App\Domain\Transaction\Services\TransactionDispatchOutbox;
use Illuminate\Console\Command;

class PublishTransactionOutboxCommand extends Command
{
    protected $signature = 'ppob:transactions:publish-outbox {--limit=200 : Jumlah maksimum catatan per percobaan}';

    protected $description = 'Kirim ulang job pembayaran supplier yang masih tercatat di outbox transaksi';

    public function handle(TransactionDispatchOutbox $outbox): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($limit === false) {
            $this->error('Limit harus berupa bilangan bulat positif.');

            return self::INVALID;
        }

        $result = $outbox->publishDue($limit);
        $this->info("Catatan outbox ditangani: {$result['completed']}");
        if ($result['deferred']) {
            $this->warn('Pengiriman antrean gagal. Catatan yang tersisa akan dicoba kembali.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
