<?php

use App\Domain\Admin\Http\Controllers\AuditLog\AdminAuditLogController;
use App\Domain\Admin\Http\Controllers\Auth\AdminLoginController;
use App\Domain\Admin\Http\Controllers\Auth\AdminTwoFactorController;
use App\Domain\Admin\Http\Controllers\Dashboard\AdminDashboardController;
use App\Domain\Admin\Http\Controllers\Export\AdminAsyncExportController;
use App\Domain\Admin\Http\Controllers\Finance\AdminLedgerMutationController;
use App\Domain\Admin\Http\Controllers\Finance\AdminReconciliationController;
use App\Domain\Admin\Http\Controllers\Finance\AdminTopupApprovalController;
use App\Domain\Admin\Http\Controllers\Finance\AdminWalletAdjustmentController;
use App\Domain\Admin\Http\Controllers\Partner\AdminPartnerController;
use App\Domain\Admin\Http\Controllers\Partner\AdminPartnerSecurityController;
use App\Domain\Admin\Http\Controllers\Partner\AdminPartnerWebhookController;
use App\Domain\Admin\Http\Controllers\Product\AdminCategoryController;
use App\Domain\Admin\Http\Controllers\Product\AdminOperatorController;
use App\Domain\Admin\Http\Controllers\Product\AdminProductController;
use App\Domain\Admin\Http\Controllers\Product\AdminProductPriceController;
use App\Domain\Admin\Http\Controllers\Profile\AdminProfileController;
use App\Domain\Admin\Http\Controllers\Provider\AdminCircuitBreakerController;
use App\Domain\Admin\Http\Controllers\Provider\AdminErrorMappingController;
use App\Domain\Admin\Http\Controllers\Provider\AdminProviderController;
use App\Domain\Admin\Http\Controllers\Provider\AdminRoutingPriorityController;
use App\Domain\Admin\Http\Controllers\Security\ConfirmPasswordController;
use App\Domain\Admin\Http\Controllers\Traffic\AdminApiTrafficController;
use App\Domain\Admin\Http\Controllers\Transaction\AdminTransactionController;
use App\Domain\Admin\Http\Controllers\Transaction\AdminTransactionExportController;
use App\Domain\Admin\Http\Controllers\Transaction\AdminTransactionRefundController;
use App\Domain\Admin\Http\Controllers\Transaction\AdminTransactionRequeryController;
use App\Domain\Admin\Http\Controllers\User\AdminUserController;
use App\Domain\Admin\Http\Controllers\V2\Product\AdminProductController as AdminProductV2Controller;
use App\Domain\Admin\Http\Controllers\V2\Promo\AdminPromoController as AdminPromoV2Controller;
use App\Domain\Admin\Http\Controllers\V2\Provider\AdminProviderController as AdminProviderV2Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

$prefix = config('admin.prefix', 'office');
$domain = config('admin.domain');

$adminRoute = Route::prefix($prefix)->name('admin.');

if (! empty($domain)) {
    $adminRoute->domain($domain);
}

$adminRoute->group(function () {
    // Admin Root / Landing
    Route::get('/', function () {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        return redirect()->route('admin.login');
    })->name('index');

    // Guest Routes
    Route::middleware(['guest:admin'])->group(function () {
        Route::get('/login', [AdminLoginController::class, 'showLoginForm'])->name('login');
        Route::post('/login', [AdminLoginController::class, 'login'])
            ->middleware('throttle:admin-login')
            ->name('login.submit');
    });

    // 2FA Challenge Route
    Route::middleware(['auth:admin'])->group(function () {
        Route::get('/two-factor', [AdminTwoFactorController::class, 'showForm'])->name('two-factor.form');
        Route::post('/two-factor', [AdminTwoFactorController::class, 'verify'])->name('two-factor.verify');
    });

    // Authenticated Admin Routes
    Route::middleware(['auth:admin', 'admin.2fa', 'admin.csp'])->group(function () {
        Route::post('/logout', [AdminLoginController::class, 'logout'])->name('logout');

        // Dashboard
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/metrics', [AdminDashboardController::class, 'metrics'])->name('dashboard.metrics');
        Route::get('/dashboard/stream', [AdminDashboardController::class, 'stream'])->name('dashboard.stream');

        // Transactions Management & Manual Interventions
        Route::prefix('transactions')->name('transactions.')->group(function () {
            Route::get('/', [AdminTransactionController::class, 'index'])->name('index');
            Route::get('/stream', [AdminTransactionController::class, 'stream'])->name('stream');

            // Asynchronous CSV Export & Tracking
            Route::post('/export/async', [AdminTransactionExportController::class, 'store'])->name('export.async');
            Route::get('/export/status/{job}', [AdminTransactionExportController::class, 'status'])->name('export.status');
            Route::get('/export/download/{job}', [AdminTransactionExportController::class, 'download'])->name('export.download');
            Route::get('/export/recent', [AdminTransactionExportController::class, 'recent'])->name('export.recent');

            Route::get('/{transaction}', [AdminTransactionController::class, 'show'])->name('show');
            Route::post('/{transaction}/requery', [AdminTransactionRequeryController::class, 'requery'])->name('requery');
            Route::post('/{transaction}/override-status', [AdminTransactionController::class, 'overrideStatus'])->name('override');
            Route::post('/{transaction}/refund', [AdminTransactionRefundController::class, 'refund'])
                ->middleware('password.confirm:admin.password.confirm')
                ->name('refund');
            Route::post('/{transaction}/retry-webhook', [AdminTransactionController::class, 'retryWebhook'])
                ->name('webhook.retry');
        });

        // Products & Categories & Operators Catalog Management
        Route::resource('categories', AdminCategoryController::class)->except(['show', 'create', 'edit']);
        Route::post('operators/detect', [AdminOperatorController::class, 'detect'])->name('operators.detect');
        Route::resource('operators', AdminOperatorController::class)->except(['show', 'create', 'edit']);
        Route::post('products/sync-provider', [AdminProductController::class, 'syncPricelist'])->name('products.sync');
        Route::post('products/bulk/status', [AdminProductController::class, 'bulkStatus'])->name('products.bulk.status');
        Route::post('products/bulk/prices', [AdminProductPriceController::class, 'bulkUpdatePrices'])->name('products.bulk.prices');
        Route::post('products/{product}/toggle', [AdminProductController::class, 'toggleStatus'])->name('products.toggle');
        Route::post('products/{product}/routes', [AdminProductController::class, 'updateRoutes'])->name('products.routes.update');
        Route::resource('products', AdminProductController::class);
        Route::put('products/{product}/prices', [AdminProductPriceController::class, 'updatePrices'])
            ->name('products.prices.update');

        // Providers & Routing Management
        Route::prefix('providers')->name('providers.')->group(function () {
            Route::get('/', [AdminProviderController::class, 'index'])->name('index');
            Route::get('/{provider}', [AdminProviderController::class, 'show'])->name('show');
            Route::put('/{provider}', [AdminProviderController::class, 'update'])->name('update');
            Route::post('/{provider}/ping', [AdminProviderController::class, 'ping'])->name('ping');
            Route::post('/{provider}/check-balance', [AdminProviderController::class, 'checkBalance'])->name('check_balance');
            Route::post('/{provider}/sync-products', [AdminProviderController::class, 'syncUpstreamProducts'])->name('sync_products');
            Route::post('/{provider}/sync-existing-products', [AdminProviderController::class, 'syncExistingUpstreamProducts'])->name('sync_existing_products');
            Route::get('/{provider}/products/preview', [AdminProviderController::class, 'previewUpstreamProducts'])->name('products.preview');
            Route::post('/{provider}/products/import-selected', [AdminProviderController::class, 'importSelectedProducts'])->name('products.import_selected');
            Route::post('/{provider}/products', [AdminProviderController::class, 'storeProduct'])->name('products.store');
            Route::put('/{provider}/products/{product}', [AdminProviderController::class, 'updateProduct'])->name('products.update');
            Route::delete('/{provider}/products/{product}', [AdminProviderController::class, 'destroyProduct'])->name('products.destroy');
            Route::post('/{provider}/error-mappings', [AdminProviderController::class, 'storeErrorMapping'])->name('error_mappings.store');
            Route::delete('/{provider}/error-mappings/{mapping}', [AdminProviderController::class, 'destroyErrorMapping'])->name('error_mappings.destroy');
            Route::post('/{provider}/toggle', [AdminProviderController::class, 'toggleStatus'])->name('toggle');
            Route::post('/{provider}/circuit-breaker/reset', [AdminCircuitBreakerController::class, 'reset'])
                ->name('circuit_breaker.reset');
            Route::put('/{provider}/circuit-breaker/config', [AdminCircuitBreakerController::class, 'updateConfig'])
                ->name('circuit_breaker.config');
        });
        Route::post('routing/priority', [AdminRoutingPriorityController::class, 'update'])
            ->name('routing.priority.update');

        // Central Response Code & Error Mappings Dictionary
        Route::prefix('error-mappings')->name('error_mappings.')->group(function () {
            Route::get('/', [AdminErrorMappingController::class, 'index'])->name('index');
            Route::post('/', [AdminErrorMappingController::class, 'store'])->name('store');
            Route::put('/{mapping}', [AdminErrorMappingController::class, 'update'])->name('update');
            Route::delete('/{mapping}', [AdminErrorMappingController::class, 'destroy'])->name('destroy');

            // Dynamic System Response Codes (Internal PPOB Standard)
            Route::post('/system-codes', [AdminErrorMappingController::class, 'storeSystemCode'])->name('system_codes.store');
            Route::put('/system-codes/{code}', [AdminErrorMappingController::class, 'updateSystemCode'])->name('system_codes.update');
            Route::delete('/system-codes/{code}', [AdminErrorMappingController::class, 'destroySystemCode'])->name('system_codes.destroy');
        });

        // Partners Management (B2B / H2H)
        Route::prefix('partners')->name('partners.')->middleware('can:manage-partners')->group(function () {
            Route::get('/', [AdminPartnerController::class, 'index'])->name('index');
            Route::get('/create', [AdminPartnerController::class, 'create'])->name('create');
            Route::post('/', [AdminPartnerController::class, 'store'])->name('store');
            Route::get('/{partner}', [AdminPartnerController::class, 'show'])->name('show');
            Route::get('/{partner}/edit', [AdminPartnerController::class, 'edit'])->name('edit');
            Route::put('/{partner}', [AdminPartnerController::class, 'update'])->name('update');
            Route::post('/{partner}/toggle', [AdminPartnerController::class, 'toggleStatus'])->name('toggle');
            Route::post('/{partner}/adjust-balance', [AdminPartnerController::class, 'adjustBalance'])->name('adjust_balance');
            Route::post('/{partner}/pricing', [AdminPartnerController::class, 'updatePricing'])->name('pricing.update');
            Route::delete('/{partner}/pricing/{product}', [AdminPartnerController::class, 'destroyPricing'])->name('pricing.destroy');

            // Security & Credentials (Password Confirmation required for rotation)
            Route::middleware(['can:rotate-partner-keys', 'password.confirm:admin.password.confirm'])->group(function () {
                Route::post('/{partner}/rotate-api-key', [AdminPartnerSecurityController::class, 'rotateApiKey'])
                    ->name('rotate_key');
                Route::post('/{partner}/rotate-api-secret', [AdminPartnerSecurityController::class, 'rotateApiSecret'])
                    ->name('rotate_secret');
            });

            // IP Whitelisting
            Route::post('/{partner}/ip-whitelist', [AdminPartnerSecurityController::class, 'addIp'])
                ->name('ip.store');
            Route::delete('/{partner}/ip-whitelist/{ip}', [AdminPartnerSecurityController::class, 'removeIp'])
                ->name('ip.destroy');

            // Webhook Ping Test & Retry
            Route::post('/{partner}/webhooks/ping', [AdminPartnerWebhookController::class, 'ping'])
                ->name('webhooks.ping');
            Route::post('/webhooks/{delivery}/retry', [AdminPartnerWebhookController::class, 'retry'])
                ->name('webhooks.retry');

            // Partner Routing & Failover Rules (ADR-004)
            Route::post('/{partner}/routing-rules', [AdminPartnerController::class, 'storeRoutingRule'])
                ->name('routing_rules.store');
            Route::delete('/{partner}/routing-rules/{rule}', [AdminPartnerController::class, 'destroyRoutingRule'])
                ->name('routing_rules.destroy');
        });

        // Mobile App Users Management (B2C / Agen Retail)
        Route::prefix('users')->name('users.')->group(function () {
            Route::get('/', [AdminUserController::class, 'index'])->name('index');
            Route::get('/{user}', [AdminUserController::class, 'show'])->name('show');
            Route::post('/{user}/toggle', [AdminUserController::class, 'toggleStatus'])->name('toggle');
            Route::post('/{user}/toggle-kyc', [AdminUserController::class, 'toggleKyc'])->name('toggle_kyc');
            Route::post('/{user}/tier', [AdminUserController::class, 'updateTier'])->name('tier.update');
            Route::post('/{user}/reset-pin', [AdminUserController::class, 'resetPin'])->name('reset_pin');
            Route::post('/{user}/adjust-balance', [AdminUserController::class, 'adjustBalance'])->name('adjust_balance');
        });

        // Finance, Topup Approvals, Double-Entry Ledger, & Reconciliation (Finance & Super Admin only)
        Route::middleware(['can:access-finance'])->prefix('finance')->name('finance.')->group(function () {
            // Topup Approvals
            Route::get('topups', [AdminTopupApprovalController::class, 'index'])->name('topups.index');
            Route::get('topups/{topup}', [AdminTopupApprovalController::class, 'show'])->name('topups.show');

            // Ledger & Export
            Route::get('ledger', [AdminLedgerMutationController::class, 'index'])->name('ledger.index');
            Route::get('ledger/export', [AdminLedgerMutationController::class, 'exportCsv'])->name('ledger.export');

            // Provider Reconciliation
            Route::get('reconciliation', [AdminReconciliationController::class, 'index'])->name('reconciliation.index');

            // Sensitive Financial Interventions (Requires Password Confirmation)
            Route::middleware(['password.confirm:admin.password.confirm'])->group(function () {
                Route::post('topups/{topup}/approve', [AdminTopupApprovalController::class, 'approve'])->name('topups.approve');
                Route::post('topups/{topup}/reject', [AdminTopupApprovalController::class, 'reject'])->name('topups.reject');

                Route::get('adjustments/create', [AdminWalletAdjustmentController::class, 'create'])->name('adjustments.create');
                Route::post('adjustments', [AdminWalletAdjustmentController::class, 'store'])->name('adjustments.store');
            });
        });

        // System & Security Audit Logs (Read-only)
        Route::prefix('audit-logs')->name('audit_logs.')->group(function () {
            Route::get('/', [AdminAuditLogController::class, 'index'])->name('index');
            Route::get('/{auditLog}', [AdminAuditLogController::class, 'show'])->name('show');
        });

        // API Traffic Monitoring (System & Security)
        Route::prefix('traffic-monitoring')->name('traffic.')->group(function () {
            Route::get('/', [AdminApiTrafficController::class, 'index'])->name('index');
            Route::get('/{id}', [AdminApiTrafficController::class, 'show'])->name('show');
        });

        // Profile & 2FA Setup (Self-Service)
        Route::get('/profile', [AdminProfileController::class, 'index'])->name('profile');
        Route::put('/profile', [AdminProfileController::class, 'update'])->name('profile.update');
        Route::post('/profile/2fa/enable', [AdminProfileController::class, 'enableTwoFactor'])->name('profile.2fa.enable');
        Route::get('/profile/2fa/setup', [AdminProfileController::class, 'showTwoFactorSetup'])->name('profile.2fa.setup');
        Route::post('/profile/2fa/confirm', [AdminProfileController::class, 'confirmTwoFactor'])->name('profile.2fa.confirm');
        Route::delete('/profile/2fa/disable', [AdminProfileController::class, 'disableTwoFactor'])->name('profile.2fa.disable');

        // Password Confirm Routes
        Route::get('/confirm-password', [ConfirmPasswordController::class, 'showConfirmForm'])->name('password.confirm');
        Route::post('/confirm-password', [ConfirmPasswordController::class, 'confirm'])->name('password.confirm.submit');

        // Sensitive Protected Action (Requires recent password confirmation)
        Route::middleware(['password.confirm:admin.password.confirm'])->get('/security/test-protected-action', function () {
            return response()->json(['status' => 'confirmed_access_granted']);
        })->name('security.test');

        // Unified Async CSV Export Routes (V1)
        Route::prefix('exports')->name('exports.')->group(function () {
            Route::get('/status/{job}', [AdminAsyncExportController::class, 'status'])->whereNumber('job')->name('status');
            Route::get('/download/{job}', [AdminAsyncExportController::class, 'download'])->whereNumber('job')->name('download');
            Route::post('/{type}/async', [AdminAsyncExportController::class, 'store'])->where('type', '[a-z_]+')->name('async');
            Route::get('/{type}/recent', [AdminAsyncExportController::class, 'recent'])->where('type', '[a-z_]+')->name('recent');
        });

        // =====================================================================
        // Admin Web V2 (Stitch UI/UX) - Isolated under /v2 prefix
        // =====================================================================
        Route::prefix('v2')->name('v2.')->group(function () {
            Route::get('/', fn () => redirect()->route('admin.v2.dashboard'))->name('index');
            Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
            Route::get('/dashboard/runtime-health', [AdminDashboardController::class, 'runtimeHealth'])->name('dashboard.runtime_health');

            // Unified Async CSV Export Routes (V2)
            Route::prefix('exports')->name('exports.')->group(function () {
                Route::get('/status/{job}', [AdminAsyncExportController::class, 'status'])->whereNumber('job')->name('status');
                Route::get('/download/{job}', [AdminAsyncExportController::class, 'download'])->whereNumber('job')->name('download');
                Route::post('/{type}/async', [AdminAsyncExportController::class, 'store'])->where('type', '[a-z_]+')->name('async');
                Route::get('/{type}/recent', [AdminAsyncExportController::class, 'recent'])->where('type', '[a-z_]+')->name('recent');
            });

            Route::get('/transactions', [AdminTransactionController::class, 'index'])->name('transactions.index');
            Route::post('/transactions/export/async', [AdminTransactionExportController::class, 'store'])->name('transactions.export.async');
            Route::get('/transactions/export/status/{job}', [AdminTransactionExportController::class, 'status'])->name('transactions.export.status');
            Route::get('/transactions/export/download/{job}', [AdminTransactionExportController::class, 'download'])->name('transactions.export.download');
            Route::get('/transactions/export/recent', [AdminTransactionExportController::class, 'recent'])->name('transactions.export.recent');
            Route::get('/transactions/{transaction}', [AdminTransactionController::class, 'show'])->name('transactions.show');
            Route::post('/transactions/{transaction}/requery', [AdminTransactionRequeryController::class, 'requery'])->name('transactions.requery');
            Route::post('/transactions/{transaction}/override-status', [AdminTransactionController::class, 'overrideStatus'])->name('transactions.override');
            Route::post('/transactions/{transaction}/refund', [AdminTransactionRefundController::class, 'refund'])
                ->middleware('password.confirm:admin.password.confirm')
                ->name('transactions.refund');
            Route::post('/transactions/{transaction}/retry-webhook', [AdminTransactionController::class, 'retryWebhook'])->name('transactions.webhook.retry');

            Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
            Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
            Route::post('/users/{user}/toggle', [AdminUserController::class, 'toggleStatus'])->name('users.toggle');
            Route::post('/users/{user}/toggle-kyc', [AdminUserController::class, 'toggleKyc'])->name('users.toggle_kyc');
            Route::post('/users/{user}/tier', [AdminUserController::class, 'updateTier'])->name('users.tier.update');
            Route::post('/users/{user}/reset-pin', [AdminUserController::class, 'resetPin'])->name('users.reset_pin');
            Route::post('/users/{user}/adjust-balance', [AdminUserController::class, 'adjustBalance'])->name('users.adjust_balance');

            Route::get('/products', [AdminProductV2Controller::class, 'index'])->name('products.index');
            Route::get('/products/create', [AdminProductV2Controller::class, 'create'])->name('products.create');
            Route::post('/products', [AdminProductV2Controller::class, 'store'])->name('products.store');
            Route::post('/products/sync-provider', [AdminProductV2Controller::class, 'syncPricelist'])->name('products.sync');
            Route::post('/products/bulk/status', [AdminProductV2Controller::class, 'bulkStatus'])->name('products.bulk.status');
            Route::post('/products/bulk/prices', [AdminProductPriceController::class, 'bulkUpdatePrices'])->name('products.bulk.prices');
            Route::get('/products/prices', [AdminProductPriceController::class, 'index'])->name('products.prices.index');
            Route::get('/products/rules', [AdminProductPriceController::class, 'rules'])->name('products.rules.index');
            Route::get('/products/price-history', [AdminProductPriceController::class, 'history'])->name('products.history.index');
            Route::get('/products/{product}/prices', [AdminProductPriceController::class, 'edit'])->name('products.prices.edit');
            Route::put('/products/{product}/prices', [AdminProductPriceController::class, 'updatePrices'])->name('products.prices.update');
            Route::get('/products/{product}/edit', [AdminProductV2Controller::class, 'edit'])->name('products.edit');
            Route::put('/products/{product}', [AdminProductV2Controller::class, 'update'])->name('products.update');
            Route::delete('/products/{product}', [AdminProductV2Controller::class, 'destroy'])->name('products.destroy');
            Route::post('/products/{product}/toggle', [AdminProductV2Controller::class, 'toggleStatus'])->name('products.toggle');
            Route::post('/products/{product}/routes', [AdminProductV2Controller::class, 'updateRoutes'])->name('products.routes.update');
            Route::prefix('providers')->name('providers.')->group(function () {
                Route::get('/', [AdminProviderV2Controller::class, 'index'])->name('index');
                Route::get('/create', [AdminProviderV2Controller::class, 'create'])->name('create');
                Route::post('/', [AdminProviderV2Controller::class, 'store'])->name('store');
                Route::post('/{provider}/circuit-breaker/open', [AdminProviderV2Controller::class, 'forceOpen'])->name('circuit_breaker.open');
                Route::put('/{provider}/security', [AdminProviderV2Controller::class, 'updateSecurity'])->name('security');
                Route::get('/{provider}', [AdminProviderV2Controller::class, 'show'])->name('show');
                Route::put('/{provider}', [AdminProviderV2Controller::class, 'update'])->name('update');
                Route::post('/{provider}/ping', [AdminProviderV2Controller::class, 'ping'])->name('ping');
                Route::post('/{provider}/check-balance', [AdminProviderV2Controller::class, 'checkBalance'])->name('check_balance');
                Route::post('/{provider}/toggle', [AdminProviderV2Controller::class, 'toggleStatus'])->name('toggle');
                Route::post('/{provider}/circuit-breaker/reset', [AdminProviderV2Controller::class, 'resetCircuitBreaker'])->name('circuit_breaker.reset');
                Route::put('/{provider}/circuit-breaker/config', [AdminProviderV2Controller::class, 'updateCircuitBreakerConfig'])->name('circuit_breaker.config');
                Route::post('/{provider}/sync-products', [AdminProviderV2Controller::class, 'syncUpstreamProducts'])->name('sync_products');
                Route::post('/{provider}/sync-existing-products', [AdminProviderV2Controller::class, 'syncExistingUpstreamProducts'])->name('sync_existing_products');
                Route::get('/{provider}/products/preview', [AdminProviderV2Controller::class, 'previewUpstreamProducts'])->name('products.preview');
                Route::post('/{provider}/products/import-selected', [AdminProviderV2Controller::class, 'importSelectedProducts'])->name('products.import_selected');
                Route::post('/{provider}/products', [AdminProviderV2Controller::class, 'storeProduct'])->name('products.store');
                Route::put('/{provider}/products/{product}', [AdminProviderV2Controller::class, 'updateProduct'])->name('products.update');
                Route::delete('/{provider}/products/{product}', [AdminProviderV2Controller::class, 'destroyProduct'])->name('products.destroy');
                Route::post('/{provider}/error-mappings', [AdminProviderV2Controller::class, 'storeErrorMapping'])->name('error_mappings.store');
                Route::delete('/{provider}/error-mappings/{mapping}', [AdminProviderV2Controller::class, 'destroyErrorMapping'])->name('error_mappings.destroy');
            });

            Route::middleware(['can:access-finance'])->prefix('finance')->name('finance.')->group(function () {
                Route::get('/topups', [AdminTopupApprovalController::class, 'index'])->name('topups.index');
                Route::get('/topups/{topup}', [AdminTopupApprovalController::class, 'show'])->name('topups.show');
                Route::get('/ledger', [AdminLedgerMutationController::class, 'index'])->name('ledger.index');
                Route::get('/ledger/export', [AdminLedgerMutationController::class, 'exportCsv'])->name('ledger.export');
                Route::get('/reconciliation', [AdminReconciliationController::class, 'settlements'])->name('reconciliation.index');
                Route::get('/reconciliation/balances', [AdminReconciliationController::class, 'balances'])->name('reconciliation.balances');
                Route::post('/reconciliation/balances/{provider}', [AdminReconciliationController::class, 'checkBalance'])->name('reconciliation.balances.check');

                Route::middleware(['password.confirm:admin.password.confirm'])->group(function () {
                    Route::post('/topups/{topup}/approve', [AdminTopupApprovalController::class, 'approve'])->name('topups.approve');
                    Route::post('/topups/{topup}/reject', [AdminTopupApprovalController::class, 'reject'])->name('topups.reject');
                    Route::get('/adjustments/create', [AdminWalletAdjustmentController::class, 'create'])->name('adjustments.create');
                    Route::post('/adjustments', [AdminWalletAdjustmentController::class, 'store'])->name('adjustments.store');
                });
            });

            Route::get('/traffic-monitoring', [AdminApiTrafficController::class, 'index'])->name('traffic.index');
            Route::get('/audit-logs', [AdminAuditLogController::class, 'index'])->name('audit_logs.index');
            Route::get('/profile', [AdminProfileController::class, 'index'])->name('profile');

            // Promo & Cashback Management (View: all admins, Manage: Super Admin & Finance)
            Route::prefix('promo')->name('promo.')->group(function () {
                Route::get('/', [AdminPromoV2Controller::class, 'index'])->name('index');
                Route::get('/export', [AdminPromoV2Controller::class, 'export'])->name('export');

                Route::middleware(['can:manage-promos'])->group(function () {
                    Route::get('/create', [AdminPromoV2Controller::class, 'create'])->name('create');
                    Route::post('/', [AdminPromoV2Controller::class, 'store'])->name('store');
                    Route::get('/{promo}/edit', [AdminPromoV2Controller::class, 'edit'])->whereNumber('promo')->name('edit');
                    Route::put('/{promo}', [AdminPromoV2Controller::class, 'update'])->whereNumber('promo')->name('update');
                    Route::post('/{promo}/toggle', [AdminPromoV2Controller::class, 'toggleStatus'])->whereNumber('promo')->name('toggle');
                });

                Route::get('/{promo}', [AdminPromoV2Controller::class, 'show'])->whereNumber('promo')->name('show');
            });
        });
    });
});
