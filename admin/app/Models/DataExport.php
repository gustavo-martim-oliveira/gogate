<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'export_type',
    'format',
    'filters',
    'status',
    'row_count',
    'disk',
    'path',
    'size_bytes',
    'error_message',
    'completed_at',
])]
class DataExport extends Model
{
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'row_count' => 'integer',
            'size_bytes' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function requiredPermission(): string
    {
        return match ($this->export_type) {
            'request_logs' => 'exports.request_logs',
            'audit_logs' => 'exports.audit_logs',
            'routes' => 'exports.routes',
            default => 'exports.routes',
        };
    }
}
