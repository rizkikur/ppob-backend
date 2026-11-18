<?php

namespace App\Domain\Ppob\Models;

use App\Domain\Transaction\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierApiLog extends Model
{
    use HasFactory;

    protected $table = 'supplier_api_logs';

    public $timestamps = false;

    protected $fillable = [
        'transaction_id',
        'provider_slug',
        'direction',
        'tracer_id',
        'action',
        'endpoint',
        'request_payload',
        'response_payload',
        'http_status',
        'duration_ms',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'response_payload' => 'array',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function isOutbound(): bool
    {
        return $this->direction === 'OUTBOUND';
    }

    public function isCallback(): bool
    {
        return $this->direction === 'INCOMING_CALLBACK';
    }
}

