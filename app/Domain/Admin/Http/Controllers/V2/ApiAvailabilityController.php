<?php

namespace App\Domain\Admin\Http\Controllers\V2;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Services\AdminAuditLogService;
use App\Domain\Admin\Services\ApiAvailabilityControlService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApiAvailabilityController extends Controller
{
    use ResolvesAdminView;

    public function index(ApiAvailabilityControlService $controls): View
    {
        return view($this->adminView('admin.v2.api_controls.index'), [
            'controls' => collect($controls->controls())->groupBy('group'),
        ]);
    }

    public function update(
        string $key,
        Request $request,
        ApiAvailabilityControlService $controls,
        AdminAuditLogService $auditLog,
    ): RedirectResponse {
        abort_unless(array_key_exists($key, config('api_controls.controls', [])), 404);

        $validated = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'current_password' => ['required', 'string', 'current_password:admin'],
        ], [
            'current_password.current_password' => 'Password admin tidak cocok.',
        ]);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $controls->update($key, (bool) $validated['is_enabled'], $admin, $auditLog);

        return redirect()->route($this->adminRoute('admin.api_controls.index'))
            ->with('success', 'Status kontrol API berhasil diperbarui.');
    }
}
