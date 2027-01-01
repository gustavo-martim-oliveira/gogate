<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'filename',
    'disk',
    'path',
    'size_bytes',
    'include_request_logs',
    'include_audit_logs',
    'status',
    'error_message',
    'started_at',
    'completed_at',
])]
class DatabaseBackup extends Model
{
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'include_request_logs' => 'boolean',
            'include_audit_logs' => 'boolean',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function modeLabel(): string
    {
        if ($this->include_request_logs && $this->include_audit_logs) {
            return 'complete';
        }
        if (! $this->include_request_logs && ! $this->include_audit_logs) {
            return 'without_both';
        }
        if (! $this->include_request_logs) {
            return 'without_request_logs';
        }

        return 'without_audit_logs';
    }
}
