<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'path', 'methods', 'upstream_id', 'rate_limit_policy_id', 'strip_prefix', 'is_active', 'require_api_key'])]
class GatewayRoute extends Model
{
    protected function casts(): array
    {
        return [
            'methods' => 'array',
            'strip_prefix' => 'boolean',
            'is_active' => 'boolean',
            'require_api_key' => 'boolean',
        ];
    }

    public function upstream(): BelongsTo
    {
        return $this->belongsTo(Upstream::class);
    }

    public function rateLimitPolicy(): BelongsTo
    {
        return $this->belongsTo(RateLimitPolicy::class);
    }

    public function requestLogs(): HasMany
    {
        return $this->hasMany(GatewayRequestLog::class, 'route_id');
    }
}
