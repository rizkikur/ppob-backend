<?php

use App\Domain\Admin\Services\QueueHealthService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ─── Scheduled Maintenance Tasks ─────────────────────────────────────────────

// 1. Bersihkan Idempotency Keys yang lebih tua dari 30 hari setiap hari pukul 02:00
Schedule::command('ppob:cleanup:idempotency --days=30')
    ->dailyAt('02:00')
    ->name('ppob-cleanup-idempotency')
    ->withoutOverlapping()
    ->runInBackground();

// 2. Bersihkan expired OTP & expired PIN token setiap jam
Schedule::command('ppob:cleanup:tokens --hours=24')
    ->hourly()
    ->name('ppob-cleanup-tokens')
    ->withoutOverlapping()
    ->runInBackground();

// 3. Health check status provider & circuit breaker setiap 5 menit
Schedule::command('ppob:health:check')
    ->everyFiveMinutes()
    ->name('ppob-health-check')
    ->withoutOverlapping()
    ->runInBackground();

// 4. Re-dispatch callback webhook mitra yang pending retry setiap menit (ADR-008)
Schedule::command('ppob:webhook:retry')
    ->everyMinute()
    ->name('ppob-webhook-retry')
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('ppob:transactions:publish-outbox')
    ->everyTenSeconds()
    ->withoutOverlapping(2);

Artisan::command('ppob:queue:audit {--prune : Hapus riwayat yang pulih lebih dari 30 hari lalu}', function (QueueHealthService $health) {
    if ($this->option('prune')) {
        $this->info('Riwayat antrean dibersihkan: '.$health->prune());
    } else {
        $health->sampleForScheduler();
    }
})->purpose('Catat perubahan kondisi antrean dan outbox');

Schedule::command('ppob:queue:audit')->everyMinute()->withoutOverlapping(2)->runInBackground();
Schedule::command('ppob:queue:audit --prune')->dailyAt('03:20')->withoutOverlapping();

// 5. Rekonsiliasi transaksi PROCESSING yang stuck (stale > 30 menit)
Schedule::command('ppob:transactions:reconcile --stale-minutes=30 --auto-resolve')
    ->everyFifteenMinutes()
    ->name('ppob-reconcile-stale')
    ->withoutOverlapping()
    ->runInBackground();

// 6. Prune API Traffic Monitoring logs yang lebih tua dari 30 hari setiap hari pukul 03:00
Schedule::command('ppob:traffic:prune --days=30')
    ->dailyAt('03:00')
    ->name('ppob-traffic-prune')
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('ppob:partitions:ensure')
    ->dailyAt('03:15')
    ->withoutOverlapping();

Schedule::command('exports:cleanup')
    ->hourly()
    ->name('admin-exports-cleanup')
    ->withoutOverlapping()
    ->runInBackground();
