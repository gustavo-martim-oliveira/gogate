<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'bucket_at',
    'target_id',
    'upstream_id',
    'route_id',
    'target_url',
    'requests_total',
    'successes',
    'errors',
    'average_latency_ms',
    'minimum_latency_ms',
    'maximum_latency_ms',
    'p50_latency_ms',
    'p95_latency_ms',
    'p99_latency_ms',
    'timeout_count',
    'connection_failure_count',
    'failover_attempt_count',
])]
class GatewayTargetMetric extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'bucket_at' => 'datetime',
            'requests_total' => 'integer',
            'successes' => 'integer',
            'errors' => 'integer',
            'average_latency_ms' => 'integer',
            'minimum_latency_ms' => 'integer',
            'maximum_latency_ms' => 'integer',
            'p50_latency_ms' => 'integer',
            'p95_latency_ms' => 'integer',
            'p99_latency_ms' => 'integer',
            'timeout_count' => 'integer',
            'connection_failure_count' => 'integer',
            'failover_attempt_count' => 'integer',
        ];
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(UpstreamTarget::class, 'target_id');
    }

    public function upstream(): BelongsTo
    {
        return $this->belongsTo(Upstream::class);
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(GatewayRoute::class);
    }
}
