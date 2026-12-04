<?php

namespace App\Domain\Admin\Http\Controllers\AuditLog;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Admin\Services\AdminAuditLogService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminAuditLogController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminAuditLogService $auditLogService
    ) {}

    /**
     * Display a paginated list of audit logs with search and filtering.
     */
    public function index(Request $request): View
    {
        $logs = $this->auditLogService
            ->buildQuery($request->only(['search', 'admin_id', 'action', 'target_type', 'date_from', 'date_to']))
            ->simplePaginate(25)
            ->withQueryString();

        if ($request->ajax() || $request->header('X-Live-Refresh') === '1') {
            return view($this->adminView('admin.audit_logs.components._audit_table'), compact('logs'));
        }

        // Distinct filters for dropdowns
        $admins = Admin::orderBy('name')->get(['id', 'name', 'email', 'role']);
        $distinctActions = AdminAuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');
        $distinctTargets = AdminAuditLog::query()
            ->whereNotNull('target_type')
            ->select('target_type')
            ->distinct()
            ->orderBy('target_type')
            ->pluck('target_type');

        return view($this->adminView('admin.audit_logs.index'), compact(
            'logs',
            'admins',
            'distinctActions',
            'distinctTargets'
        ));
    }

    /**
     * Display detailed information and JSON diff for a specific audit log.
     */
    public function show(AdminAuditLog $auditLog): View
    {
        $auditLog->load('admin');

        return view('admin.audit_logs.show', compact('auditLog'));
    }
}
