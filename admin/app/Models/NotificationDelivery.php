<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'channel',
    'event_id',
    'event_type',
    'severity',
    'service_name',
    'route_path',
    'status',
    'attempts',
    'http_status',
    'error_message',
    'payload',
    'sent_at',
])]
class NotificationDelivery extends Model
{
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'http_status' => 'integer',
            'payload' => 'array',
            'sent_at' => 'datetime',
        ];
    }
}
