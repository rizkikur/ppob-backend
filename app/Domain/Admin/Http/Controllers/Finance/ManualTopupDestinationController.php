<?php

namespace App\Domain\Admin\Http\Controllers\Finance;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Services\AdminAuditLogService;
use App\Domain\Wallet\Models\ManualTopupDestination;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ManualTopupDestinationController extends Controller
{
    use ResolvesAdminView;

    public function edit(): View
    {
        return view($this->adminView('admin.finance.topups.destination'), [
            'destination' => ManualTopupDestination::current(),
            'updateUrl' => route($this->adminRoute('admin.finance.topup-destination.update')),
        ]);
    }

    public function update(Request $request, AdminAuditLogService $auditLog): RedirectResponse
    {
        $request->validate([
            'bank_name' => ['required', 'string', 'max:80'],
            'account_number' => ['required', 'string', 'regex:/\A[0-9]{1,32}\z/'],
            'account_name' => ['required', 'string', 'max:120'],
            'current_password' => ['required', 'string', 'current_password:admin'],
        ], [
            'account_number.regex' => 'Nomor rekening harus berisi angka tanpa spasi atau tanda hubung.',
            'current_password.current_password' => 'Password admin tidak cocok.',
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $destination = $request->only(['bank_name', 'account_number', 'account_name']);

        DB::transaction(function () use ($destination, $auditLog, $admin) {
            $activeDestination = ManualTopupDestination::query()->where('is_active', true)->lockForUpdate()->first();
            if ($activeDestination === null) {
                $activeDestination = ManualTopupDestination::query()->create([...$destination, 'is_active' => true]);
            } else {
                $activeDestination->update($destination);
            }

            $auditLog->log(
                admin: $admin,
                action: 'finance.manual_topup_destination_updated',
                target: $activeDestination,
            );
        });

        return redirect()->route($this->adminRoute('admin.finance.topup-destination.edit'))
            ->with('success', 'Rekening tujuan top-up berhasil disimpan.');
    }
}
