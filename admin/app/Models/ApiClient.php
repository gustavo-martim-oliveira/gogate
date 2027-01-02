<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['name', 'description', 'is_active'])]
class ApiClient extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(ApiKey::class)->orderByDesc('id');
    }

    public function policy(): HasOne
    {
        return $this->hasOne(ApiClientPolicy::class);
    }

    public function requestLogs(): HasMany
    {
        return $this->hasMany(GatewayRequestLog::class);
    }
}
