<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'upstream_id',
    'url',
    'weight',
    'is_healthy',
    'is_active',
    'priority',
    'health_state',
    'last_checked_at',
    'last_failed_at',
    'last_error',
    'consecutive_failures',
    'last_recovery_at',
    'manual_reintegrated_at',
    'last_latency_ms',
    'rate_limit_enabled',
    'rate_limit_max_requests',
    'rate_limit_window_seconds',
])]
class UpstreamTarget extends Model
{
    protected function casts(): array
    {
        return [
            'weight' => 'integer',
            'is_healthy' => 'boolean',
            'is_active' => 'boolean',
            'priority' => 'integer',
            'consecutive_failures' => 'integer',
            'last_latency_ms' => 'integer',
            'last_checked_at' => 'datetime',
            'last_failed_at' => 'datetime',
            'last_recovery_at' => 'datetime',
            'manual_reintegrated_at' => 'datetime',
            'rate_limit_enabled' => 'boolean',
            'rate_limit_max_requests' => 'integer',
            'rate_limit_window_seconds' => 'integer',
        ];
    }

    public function upstream(): BelongsTo
    {
        return $this->belongsTo(Upstream::class);
    }
}
