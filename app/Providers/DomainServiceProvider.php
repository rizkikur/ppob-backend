<?php

namespace App\Providers;

use App\Domain\Admin\Commands\CleanupExportsCommand;
use App\Domain\Admin\Commands\PruneApiTrafficLogsCommand;
use App\Domain\Auth\Contracts\OtpDriverInterface;
use App\Domain\Auth\Contracts\OtpSenderInterface;
use App\Domain\Auth\Drivers\FonnteOtpDriver;
use App\Domain\Auth\Drivers\WaBizOtpDriver;
use App\Domain\Auth\Models\User;
use App\Domain\Inquiry\Services\InquiryService;
use App\Domain\Partner\Commands\RetryFailedWebhooksCommand;
use App\Domain\Ppob\Commands\CheckProviderHealthCommand;
use App\Domain\Ppob\Commands\InspectQueueCommand;
use App\Domain\Ppob\Commands\TestMLinkSupplierCommand;
use App\Domain\Ppob\Services\CircuitBreakerService;
use App\Domain\Ppob\Services\PpobService;
use App\Domain\Ppob\Services\SupplierRoutingService;
use App\Domain\Promo\Services\PromoService;
use App\Domain\Security\Commands\CleanupExpiredTokensCommand;
use App\Domain\Shared\Commands\TestOperationalAlertCommand;
use App\Domain\Shared\Services\OperationalAlertService;
use App\Domain\Transaction\Commands\AggregateDailyTransactionMetricsCommand;
use App\Domain\Transaction\Commands\CleanupIdempotencyKeysCommand;
use App\Domain\Transaction\Commands\EnsureTransactionPartitionsCommand;
use App\Domain\Transaction\Commands\PublishTransactionOutboxCommand;
use App\Domain\Transaction\Commands\ReconcileStaleTransactionsCommand;
use App\Domain\Transaction\Models\Transaction;
use App\Domain\Transaction\Observers\TransactionObserver;
use App\Domain\Transaction\Services\TransactionDispatchOutbox;
use App\Domain\Transaction\Services\TransactionEventStreamer;
use App\Domain\Transaction\Services\TransactionMetricService;
use App\Domain\Transaction\Services\TransactionService;
use App\Domain\Wallet\Drivers\FakeGatewayDriver;
use App\Domain\Wallet\Drivers\MidtransGatewayDriver;
use App\Domain\Wallet\Services\TopupService;
use App\Domain\Wallet\Services\WalletService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * DomainServiceProvider — pendaftaran semua binding interface → implementasi.
 *
 * Setiap domain yang punya interface contract WAJIB didaftarkan di sini.
 * Ini adalah satu-satunya tempat "keputusan implementasi" diputuskan.
 */
class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // ─── Auth: OTP Driver (OtpDriverInterface — Phase 1) ──────────────────
        $this->app->bind(OtpDriverInterface::class, function () {
            return match (config('ppob.otp.driver')) {
                'wabiz' => $this->app->make(WaBizOtpDriver::class),
                default => $this->app->make(FonnteOtpDriver::class),
            };
        });

        // ─── Auth: OTP Sender (OtpSenderInterface — legacy alias) ─────────────
        $this->app->bind(OtpSenderInterface::class, function () {
            return match (config('ppob.otp.driver')) {
                'wabiz' => $this->app->make(WaBizOtpDriver::class),
                default => $this->app->make(FonnteOtpDriver::class),
            };
        });

        // ─── Wallet: Services & Payment Gateway ──────────────────────────────
        $this->app->singleton(WalletService::class);
        $this->app->singleton(TopupService::class);
        $this->app->singleton(FakeGatewayDriver::class);

        // Driver dipilih secara dinamis di TopupService berdasarkan request field
        $this->app->bind('gateway.midtrans', MidtransGatewayDriver::class);

        // ─── Inquiry & PPOB Services ──────────────────────────────────────────
        $this->app->singleton(CircuitBreakerService::class);
        $this->app->singleton(SupplierRoutingService::class);
        $this->app->singleton(PpobService::class);
        $this->app->singleton(InquiryService::class);
        $this->app->singleton(TransactionService::class);
        $this->app->singleton(TransactionMetricService::class);
        $this->app->singleton(TransactionEventStreamer::class);
        $this->app->singleton(OperationalAlertService::class);
        $this->app->singleton(PromoService::class);
    }

    public function boot(): void
    {
        // Daftarkan model User domain sebagai provider autentikasi Sanctum
        config(['auth.providers.users.model' => User::class]);

        // Daftarkan TransactionObserver untuk pelacakan metrik real-time & agregasi harian
        Transaction::observe(TransactionObserver::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                InspectQueueCommand::class,
                CleanupIdempotencyKeysCommand::class,
                EnsureTransactionPartitionsCommand::class,
                CleanupExpiredTokensCommand::class,
                CheckProviderHealthCommand::class,
                RetryFailedWebhooksCommand::class,
                AggregateDailyTransactionMetricsCommand::class,
                CleanupExportsCommand::class,
                TestOperationalAlertCommand::class,
                ReconcileStaleTransactionsCommand::class,
                PublishTransactionOutboxCommand::class,
                TestMLinkSupplierCommand::class,
                PruneApiTrafficLogsCommand::class,
            ]);

            if ($this->app->environment('local')) {
                $nextOutboxCheck = 0;
                Queue::looping(static function () use (&$nextOutboxCheck): void {
                    if (time() < $nextOutboxCheck) {
                        return;
                    }

                    $nextOutboxCheck = time() + 15;
                    try {
                        app(TransactionDispatchOutbox::class)->publishDue(25);
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                });
            }
        }
    }
}
