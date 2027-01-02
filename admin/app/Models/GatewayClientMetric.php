<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'bucket_at',
    'api_client_id',
    'requests_total',
    'successes',
    'errors',
    'blocked_total',
    'average_latency_ms',
    'p95_latency_ms',
])]
class GatewayClientMetric extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'bucket_at' => 'datetime',
            'api_client_id' => 'integer',
            'requests_total' => 'integer',
            'successes' => 'integer',
            'errors' => 'integer',
            'blocked_total' => 'integer',
            'average_latency_ms' => 'integer',
            'p95_latency_ms' => 'integer',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class, 'api_client_id');
    }
}
