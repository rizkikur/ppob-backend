<?php

namespace App\Domain\Admin\Services;

use App\Domain\Admin\Models\Admin;
use App\Domain\Admin\Models\AdminAuditLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AdminAuditLogService
{
    /**
     * Record an audit log entry for an admin action.
     *
     * @param  array<string, mixed>|null  $changes
     */
    public function log(
        Admin $admin,
        string $action,
        ?Model $target = null,
        ?array $changes = null,
        ?string $reason = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AdminAuditLog {
        $targetType = $target ? class_basename($target) : null;

        $auditLog = AdminAuditLog::create([
            'admin_id' => $admin->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $target ? (string) $target->getKey() : null,
            'changes' => $changes,
            'reason' => $reason,
            'ip_address' => $ipAddress ?? request()->ip() ?? '127.0.0.1',
            'user_agent' => $userAgent ?? request()->userAgent() ?? 'System',
            'created_at' => now(),
        ]);

        try {
            app(AdminSummaryService::class)->recordAuditFacet($action, $targetType);
        } catch (\Throwable) {
            // Never fail audit logging if summary snapshot update fails
        }

        return $auditLog;
    }

    /**
     * Build filtered query for admin audit logs (reused by UI & async export).
     *
     * @param  array<string, mixed>  $filters
     */
    public function buildQuery(array $filters = []): Builder
    {
        $query = AdminAuditLog::query()->with('admin')->latest('id');

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('target_id', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['admin_id'])) {
            $query->where('admin_id', (int) $filters['admin_id']);
        }

        if (! empty($filters['action'])) {
            $query->where('action', (string) $filters['action']);
        }

        if (! empty($filters['target_type'])) {
            $query->where('target_type', (string) $filters['target_type']);
        }

        if (! empty($filters['date_from'])) {
            $query->where('created_at', '>=', Carbon::parse((string) $filters['date_from'])->startOfDay());
        }

        if (! empty($filters['date_to'])) {
            $query->where('created_at', '<=', Carbon::parse((string) $filters['date_to'])->endOfDay());
        }

        return $query;
    }
}
