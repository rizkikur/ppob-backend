<?php

namespace App\Domain\Admin\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ApiTrafficLog extends Model
{
    use HasFactory;

    protected $table = 'api_traffic_logs';

    /**
     * Append-only table: created_at only, no updated_at.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'request_id',
        'client_type',
        'client_id',
        'client_name',
        'ip_address',
        'user_agent',
        'method',
        'endpoint',
        'route_name',
        'http_status',
        'response_time_ms',
        'request_headers',
        'request_body',
        'response_headers',
        'response_body',
        'error_message',
        'created_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'http_status' => 'integer',
            'response_time_ms' => 'integer',
            'request_headers' => 'array',
            'request_body' => 'array',
            'response_headers' => 'array',
            'response_body' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Status classification helpers
     */
    public function isSuccess(): bool
    {
        return $this->http_status >= 200 && $this->http_status < 300;
    }

    public function isClientError(): bool
    {
        return $this->http_status >= 400 && $this->http_status < 500;
    }

    public function isServerError(): bool
    {
        return $this->http_status >= 500;
    }

    /**
     * Tailwind badge CSS classes for HTTP status
     */
    public function getStatusBadgeClass(): string
    {
        if ($this->http_status >= 200 && $this->http_status < 300) {
            return 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/30';
        }
        if ($this->http_status >= 300 && $this->http_status < 400) {
            return 'bg-cyan-500/10 text-cyan-400 border border-cyan-500/30';
        }
        if ($this->http_status >= 400 && $this->http_status < 500) {
            return 'bg-amber-500/10 text-amber-400 border border-amber-500/30';
        }
        return 'bg-rose-500/10 text-rose-400 border border-rose-500/30';
    }

    /**
     * Tailwind badge CSS classes for Method
     */
    public function getMethodBadgeClass(): string
    {
        return match (strtoupper((string) $this->method)) {
            'GET' => 'bg-sky-500/10 text-sky-400 border border-sky-500/30',
            'POST' => 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/30',
            'PUT', 'PATCH' => 'bg-amber-500/10 text-amber-400 border border-amber-500/30',
            'DELETE' => 'bg-rose-500/10 text-rose-400 border border-rose-500/30',
            default => 'bg-slate-500/10 text-slate-400 border border-slate-500/30',
        };
    }

    /**
     * Tailwind badge CSS classes for Client Type
     */
    public function getClientBadgeClass(): string
    {
        return match ($this->client_type) {
            'mobile_user' => 'bg-indigo-500/10 text-indigo-400 border border-indigo-500/30',
            'b2b_partner' => 'bg-purple-500/10 text-purple-400 border border-purple-500/30',
            'vendor_callback' => 'bg-teal-500/10 text-teal-400 border border-teal-500/30',
            default => 'bg-slate-500/10 text-slate-400 border border-slate-500/30',
        };
    }

    /**
     * Filter scope for query building in admin list
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        if (!empty($filters['search'])) {
            $search = '%' . trim($filters['search']) . '%';
            $query->where(function (Builder $q) use ($search) {
                $q->where('endpoint', 'like', $search)
                    ->orWhere('request_id', 'like', $search)
                    ->orWhere('ip_address', 'like', $search)
                    ->orWhere('client_name', 'like', $search);
            });
        }

        if (!empty($filters['status_category'])) {
            match ($filters['status_category']) {
                '2xx' => $query->whereBetween('http_status', [200, 299]),
                '4xx' => $query->whereBetween('http_status', [400, 499]),
                '5xx' => $query->whereBetween('http_status', [500, 599]),
                default => null,
            };
        }

        if (!empty($filters['http_status']) && is_numeric($filters['http_status'])) {
            $query->where('http_status', (int) $filters['http_status']);
        }

        if (!empty($filters['method'])) {
            $query->where('method', strtoupper($filters['method']));
        }

        if (!empty($filters['client_type'])) {
            $query->where('client_type', $filters['client_type']);
        }

        if (!empty($filters['from_date'])) {
            $query->where('created_at', '>=', $filters['from_date'] . ' 00:00:00');
        }

        if (!empty($filters['to_date'])) {
            $query->where('created_at', '<=', $filters['to_date'] . ' 23:59:59');
        }

        return $query;
    }
}

