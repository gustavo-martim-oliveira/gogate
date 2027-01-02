<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'api_client_id',
    'is_active',
    'allowed_upstream_ids',
    'allowed_route_ids',
    'allowed_methods',
    'allowed_paths',
])]
class ApiClientPolicy extends Model
{
    public const HTTP_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'allowed_upstream_ids' => 'array',
            'allowed_route_ids' => 'array',
            'allowed_methods' => 'array',
            'allowed_paths' => 'array',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class, 'api_client_id');
    }

    /**
     * Validate a path pattern using the same syntax as the Go router:
     * exact segments, full-segment {parameters}, and a single trailing /* wildcard.
     */
    public static function isValidPathPattern(string $pattern): bool
    {
        $normalized = trim($pattern);
        if ($normalized === '') {
            return false;
        }
        if (! str_starts_with($normalized, '/')) {
            return false;
        }
        $normalized = rtrim($normalized, '/');
        if ($normalized === '') {
            $normalized = '/';
        }

        if (str_ends_with($normalized, '/*')) {
            $normalized = substr($normalized, 0, -2);
            if ($normalized === '') {
                $normalized = '/';
            }
        }
        if (str_contains($normalized, '*')) {
            return false;
        }

        $segments = array_filter(explode('/', trim($normalized, '/')), static fn (string $segment): bool => $segment !== '');
        foreach ($segments as $segment) {
            if (! str_contains($segment, '{') && ! str_contains($segment, '}')) {
                continue;
            }
            if (strlen($segment) < 3 || ! str_starts_with($segment, '{') || ! str_ends_with($segment, '}')) {
                return false;
            }
            $name = substr($segment, 1, -1);
            if ($name === '' || str_contains($name, '{') || str_contains($name, '}')) {
                return false;
            }
        }

        return true;
    }
}
