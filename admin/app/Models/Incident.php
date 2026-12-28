<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'upstream_id',
    'upstream_target_id',
    'gateway_route_id',
    'title',
    'service_name',
    'route_path',
    'occurrence_type',
    'severity',
    'status',
    'opened_at',
    'resolved_at',
    'duration_ms',
    'metadata',
])]
class Incident extends Model
{
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'opened_at' => 'datetime',
            'resolved_at' => 'datetime',
            'duration_ms' => 'integer',
        ];
    }

    public function upstream(): BelongsTo
    {
        return $this->belongsTo(Upstream::class);
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(UpstreamTarget::class, 'upstream_target_id');
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(GatewayRoute::class, 'gateway_route_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(IncidentEvent::class)->orderByDesc('occurred_at');
    }
}
