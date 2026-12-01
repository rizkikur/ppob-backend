<?php

namespace App\Domain\Admin\Http\Controllers\Transaction;

use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Services\AdminTransactionManagementService;
use App\Domain\Transaction\Models\Transaction;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminTransactionRequeryController extends Controller
{
    public function __construct(
        protected AdminTransactionManagementService $transactionService
    ) {}

    /**
     * Requery status from provider and update transaction if needed.
     */
    public function requery(Transaction $transaction, Request $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = auth('admin')->user();

        try {
            $result = $this->transactionService->requeryProvider($transaction, $admin);

            $message = match ($result['status'] ?? null) {
                'success' => 'Supplier mengonfirmasi transaksi berhasil.',
                'failed' => 'Supplier mengonfirmasi transaksi gagal.',
                default => 'Supplier belum mengonfirmasi status akhir transaksi.',
            };

            return redirect()
                ->route('admin.transactions.show', $transaction)
                ->with('success', $message);
        } catch (\Throwable $e) {
            report($e);

            return redirect()
                ->route('admin.transactions.show', $transaction)
                ->with('error', 'Status transaksi belum bisa dicek ke supplier. Coba lagi nanti.');
        }
    }
}
