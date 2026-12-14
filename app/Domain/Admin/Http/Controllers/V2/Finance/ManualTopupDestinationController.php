<?php

namespace App\Domain\Admin\Http\Controllers\V2\Finance;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Services\AdminAuditLogService;
use App\Domain\Wallet\Models\ManualTopupDestination;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ManualTopupDestinationController extends Controller
{
    use ResolvesAdminView;

    public function edit(): View
    {
        return view($this->adminView('admin.v2.finance.topups.destination'), [
            'destinations' => ManualTopupDestination::query()->orderByDesc('is_active')->orderBy('bank_name')->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view($this->adminView('admin.v2.finance.topups.destination_form'), [
            'destination' => new ManualTopupDestination,
            'formAction' => route($this->adminRoute('admin.finance.topup-destination.store')),
            'formMethod' => 'POST',
            'formTitle' => 'Tambah rekening tujuan',
        ]);
    }

    public function store(Request $request, AdminAuditLogService $auditLog): RedirectResponse
    {
        $validated = $this->validatedDestination($request);
        /** @var Admin $admin */
        $admin = $request->user('admin');

        $destination = DB::transaction(function () use ($validated, $auditLog, $admin): ManualTopupDestination {
            $destination = ManualTopupDestination::query()->create([
                ...$validated,
                'is_active' => false,
            ]);

            $auditLog->log(admin: $admin, action: 'finance.manual_topup_destination_created', target: $destination);

            return $destination;
        });

        Cache::forget('manual_topup_destinations_active');

        return redirect()->route($this->adminRoute('admin.finance.topup-destination.edit'))
            ->with('success', 'Rekening tujuan berhasil ditambahkan.');
    }

    public function editDestination(ManualTopupDestination $destination): View
    {
        return view($this->adminView('admin.v2.finance.topups.destination_form'), [
            'destination' => $destination,
            'formAction' => route($this->adminRoute('admin.finance.topup-destination.update'), $destination),
            'formMethod' => 'PUT',
            'formTitle' => 'Ubah rekening tujuan',
        ]);
    }

    public function update(Request $request, ManualTopupDestination $destination, AdminAuditLogService $auditLog): RedirectResponse
    {
        $validated = $this->validatedDestination($request);
        $isActive = $request->has('is_active')
            ? $request->validate(['is_active' => ['required', 'boolean']])['is_active']
            : $destination->is_active;
        /** @var Admin $admin */
        $admin = $request->user('admin');

        DB::transaction(function () use ($validated, $isActive, $destination, $auditLog, $admin): void {
            $destination->update([
                ...$validated,
                'is_active' => (bool) $isActive,
            ]);
            $auditLog->log(admin: $admin, action: 'finance.manual_topup_destination_updated', target: $destination);
        });

        Cache::forget('manual_topup_destinations_active');

        return redirect()->route($this->adminRoute('admin.finance.topup-destination.edit'))
            ->with('success', 'Rekening tujuan berhasil diperbarui.');
    }

    public function activate(ManualTopupDestination $destination, Request $request, AdminAuditLogService $auditLog): RedirectResponse
    {
        $this->validateCurrentPassword($request);
        /** @var Admin $admin */
        $admin = $request->user('admin');

        DB::transaction(function () use ($destination, $auditLog, $admin): void {
            $destination->update(['is_active' => true]);
            $auditLog->log(admin: $admin, action: 'finance.manual_topup_destination_activated', target: $destination);
        });

        Cache::forget('manual_topup_destinations_active');

        return redirect()->route($this->adminRoute('admin.finance.topup-destination.edit'))
            ->with('success', 'Rekening tujuan berhasil diaktifkan untuk top-up.');
    }

    public function deactivate(ManualTopupDestination $destination, Request $request, AdminAuditLogService $auditLog): RedirectResponse
    {
        $this->validateCurrentPassword($request);
        /** @var Admin $admin */
        $admin = $request->user('admin');

        DB::transaction(function () use ($destination, $auditLog, $admin): void {
            $destination->update(['is_active' => false]);
            $auditLog->log(admin: $admin, action: 'finance.manual_topup_destination_deactivated', target: $destination);
        });

        Cache::forget('manual_topup_destinations_active');

        return redirect()->route($this->adminRoute('admin.finance.topup-destination.edit'))
            ->with('success', 'Rekening tujuan berhasil dinonaktifkan.');
    }

    public function destroy(ManualTopupDestination $destination, Request $request, AdminAuditLogService $auditLog): RedirectResponse
    {
        $this->validateCurrentPassword($request);
        /** @var Admin $admin */
        $admin = $request->user('admin');

        DB::transaction(function () use ($destination, $auditLog, $admin): void {
            $wasActive = $destination->is_active;
            $replacement = $wasActive
                ? ManualTopupDestination::query()->whereKeyNot($destination->id)->orderBy('id')->lockForUpdate()->first()
                : null;

            if ($wasActive && $replacement === null) {
                throw ValidationException::withMessages([
                    'account' => 'Simpan atau aktifkan rekening lain sebelum menghapus rekening aktif terakhir.',
                ]);
            }

            $destination->delete();
            $auditLog->log(admin: $admin, action: 'finance.manual_topup_destination_deleted', target: $destination);

            if ($replacement !== null) {
                $replacement->update(['is_active' => true]);
            }
        });

        Cache::forget('manual_topup_destinations_active');

        return redirect()->route($this->adminRoute('admin.finance.topup-destination.edit'))
            ->with('success', 'Rekening tujuan berhasil dihapus.');
    }

    /** @return array{bank_name: string, account_number: string, account_name: string} */
    private function validatedDestination(Request $request): array
    {
        $validated = $request->validate([
            'bank_name' => ['required', 'string', 'max:80'],
            'account_number' => ['required', 'string', 'regex:/\A[0-9]{1,32}\z/'],
            'account_name' => ['required', 'string', 'max:120'],
            'current_password' => ['required', 'string', 'current_password:admin'],
        ], [
            'account_number.regex' => 'Nomor rekening harus berisi angka tanpa spasi atau tanda hubung.',
            'current_password.current_password' => 'Password admin tidak cocok.',
        ]);

        return [
            'bank_name' => $validated['bank_name'],
            'account_number' => $validated['account_number'],
            'account_name' => $validated['account_name'],
        ];
    }

    private function validateCurrentPassword(Request $request): void
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password:admin'],
        ], [
            'current_password.current_password' => 'Password admin tidak cocok.',
        ]);
    }
}
