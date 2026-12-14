<?php

namespace App\Domain\Admin\Http\Controllers\V2\AuditLog;

use App\Domain\Admin\Http\Controllers\Concerns\ResolvesAdminView;
use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Admin\Services\AdminAuditLogService;
use App\Domain\Admin\Services\AdminSummaryService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class AdminAuditLogController extends Controller
{
    use ResolvesAdminView;

    public function __construct(
        protected AdminAuditLogService $auditLogService,
        protected AdminSummaryService $summaryService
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

        // Cached dropdowns (plain scalar arrays to avoid Eloquent Collection unserialize issues) & pre-aggregated summary facets
        $adminRows = Cache::remember('admin:dropdown:admins:list', 300, fn () => Admin::orderBy('name')
            ->get(['id', 'name', 'email', 'role'])
            ->map(fn ($adm) => [
                'id' => $adm->id,
                'name' => $adm->name,
                'role' => $adm->role->value ?? (string) $adm->role,
            ])
            ->all());
        $admins = collect($adminRows)->map(fn (array $row) => (object) $row);
        $facets = $this->summaryService->getAuditLogFacets();
        $distinctActions = collect($facets['actions'] ?? []);
        $distinctTargets = collect($facets['targets'] ?? []);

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
