<?php

namespace App\Models;

use App\Enums\LoadBalancerAlgorithm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'algorithm', 'is_active', 'require_api_key'])]
class Upstream extends Model
{
    protected function casts(): array
    {
        return [
            'algorithm' => LoadBalancerAlgorithm::class,
            'is_active' => 'boolean',
            'require_api_key' => 'boolean',
        ];
    }

    public function targets(): HasMany
    {
        return $this->hasMany(UpstreamTarget::class)->orderBy('id');
    }

    public function routes(): HasMany
    {
        return $this->hasMany(GatewayRoute::class);
    }

    public function requestLogs(): HasMany
    {
        return $this->hasMany(GatewayRequestLog::class);
    }
}
