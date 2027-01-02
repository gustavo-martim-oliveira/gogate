<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'request_id',
    'route_id',
    'upstream_id',
    'api_client_id',
    'method',
    'path',
    'response_status',
    'block_reason',
    'response_time_ms',
    'ip_address',
    'target_id',
    'target_url',
    'attempts',
    'failover_executed',
    'error',
    'created_at',
])]
class GatewayRequestLog extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'response_status' => 'integer',
            'response_time_ms' => 'integer',
            'attempts' => 'integer',
            'failover_executed' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(GatewayRoute::class, 'route_id');
    }

    public function upstream(): BelongsTo
    {
        return $this->belongsTo(Upstream::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class, 'api_client_id');
    }

    public function failoverEvents(): HasMany
    {
        return $this->hasMany(IncidentEvent::class, 'request_id', 'request_id');
    }
}
