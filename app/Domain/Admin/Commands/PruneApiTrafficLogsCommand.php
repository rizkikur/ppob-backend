<?php

namespace App\Domain\Admin\Commands;

use App\Domain\Admin\Models\ApiTrafficLog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

class PruneApiTrafficLogsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ppob:traffic:prune
                            {--days=30 : Jumlah hari retensi log yang dipertahankan}
                            {--chunk=1000 : Ukuran batch pemrosesan record}
                            {--no-archive : Lewati proses backup ke file arsip}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Bersihkan log API Traffic Monitoring yang telah melewati batas retensi data dan arsipkan ke cold storage';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = (int) $this->option('days');
        $chunkSize = (int) $this->option('chunk');
        $skipArchive = (bool) $this->option('no-archive');

        if ($days < 1) {
            $this->error('Parameter --days harus bernilai minimal 1 hari.');
            return self::FAILURE;
        }

        $cutoff = Carbon::now()->subDays($days);
        $this->info("Memproses log traffic API sebelum: {$cutoff->toDateTimeString()} (retensi aktif: {$days} hari)...");

        $archiveDir = storage_path('logs/traffic');
        if (!$skipArchive) {
            File::ensureDirectoryExists($archiveDir);
        }

        $totalArchived = 0;
        $totalDeleted = 0;

        do {
            // Ambil batch record yang melewati masa retensi
            $records = ApiTrafficLog::where('created_at', '<', $cutoff)
                ->orderBy('id', 'asc')
                ->limit($chunkSize)
                ->get();

            if ($records->isEmpty()) {
                break;
            }

            $idsToDelete = [];

            if (!$skipArchive) {
                // Group record per bulan untuk file arsip bulanan: traffic-archive-YYYY-MM.log.jsonl
                $grouped = $records->groupBy(function ($item) {
                    return $item->created_at ? $item->created_at->format('Y-m') : Carbon::now()->format('Y-m');
                });

                foreach ($grouped as $yearMonth => $items) {
                    $archiveFile = "{$archiveDir}/traffic-archive-{$yearMonth}.log.jsonl";
                    $fileHandle = fopen($archiveFile, 'ab');

                    if ($fileHandle) {
                        foreach ($items as $item) {
                            $jsonLine = json_encode($item->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
                            fwrite($fileHandle, $jsonLine);
                            $totalArchived++;
                            $idsToDelete[] = $item->id;
                        }
                        fclose($fileHandle);
                    } else {
                        $this->warn("Gagal membuka file arsip: {$archiveFile}. Melewati batch ini.");
                    }
                }
            } else {
                $idsToDelete = $records->pluck('id')->toArray();
            }

            // Hapus record yang telah berhasil dibackup
            if (!empty($idsToDelete)) {
                $deleted = ApiTrafficLog::whereIn('id', $idsToDelete)->delete();
                $totalDeleted += $deleted;
                $this->output->write('.');
            }
        } while ($records->count() >= $chunkSize);

        $this->newLine();

        if (!$skipArchive && $totalArchived > 0) {
            $this->info("✓ Berhasil mengarsipkan {$totalArchived} baris data traffic ke direktori: {$archiveDir}");
        }

        $this->info("✓ Pembersihan selesai. Total {$totalDeleted} record traffic log berhasil dihapus dari tabel SQL.");

        return self::SUCCESS;
    }
}
