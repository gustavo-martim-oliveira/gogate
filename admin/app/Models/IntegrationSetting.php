<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'key',
    'enabled',
    'config',
    'secret',
    'last_status',
    'last_error',
    'last_tested_at',
    'updated_by',
])]
class IntegrationSetting extends Model
{
    protected $hidden = [
        'secret',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'config' => 'array',
            'secret' => 'encrypted:array',
            'last_tested_at' => 'datetime',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function hasSecret(string $field): bool
    {
        $secrets = $this->secret ?? [];

        return isset($secrets[$field]) && trim((string) $secrets[$field]) !== '';
    }

    public function getSecretValue(string $field, ?string $default = null): ?string
    {
        $secrets = $this->secret ?? [];

        return isset($secrets[$field]) && trim((string) $secrets[$field]) !== ''
            ? (string) $secrets[$field]
            : $default;
    }
}
