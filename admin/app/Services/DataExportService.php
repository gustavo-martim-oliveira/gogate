<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DataExport;
use App\Models\GatewayRoute;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class DataExportService
{
    public function __construct(private readonly GatewayRequestLogAnalytics $requestLogAnalytics) {}

    public function run(DataExport $export): DataExport
    {
        $disk = Storage::disk($export->disk ?: 'local');
        $extension = $export->format === 'json' ? 'json' : 'csv';
        $filename = sprintf('export-%s-%d-%s.%s', $export->export_type, $export->id, now()->format('Ymd-His'), $extension);
        $path = 'exports/'.$filename;

        $disk->makeDirectory('exports');
        $absolutePath = $disk->path($path);

        $export->update([
            'status' => 'processing',
            'path' => $path,
            'error_message' => null,
        ]);

        $handle = @fopen($absolutePath, 'wb');
        if ($handle === false) {
            $export->update([
                'status' => 'failed',
                'error_message' => 'Could not open export file for writing.',
                'completed_at' => now(),
            ]);

            return $export->fresh();
        }

        try {
            $filters = $export->filters ?? [];
            $rowCount = match ($export->export_type) {
                'request_logs' => $this->exportRequestLogs($handle, $export->format, $filters),
                'audit_logs' => $this->exportAuditLogs($handle, $export->format, $filters),
                'routes' => $this->exportRoutes($handle, $export->format, $filters),
                default => throw new RuntimeException("Unsupported export type: {$export->export_type}"),
            };

            fclose($handle);
            $handle = null;

            $export->update([
                'status' => 'completed',
                'row_count' => $rowCount,
                'size_bytes' => (int) filesize($absolutePath),
                'completed_at' => now(),
                'error_message' => null,
            ]);
        } catch (Throwable $exception) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            @unlink($absolutePath);

            $export->update([
                'status' => 'failed',
                'error_message' => substr($exception->getMessage(), 0, 2000),
                'completed_at' => now(),
            ]);
        }

        return $export->fresh();
    }

    /**
     * @param  resource  $handle
     * @param  array<string, mixed>  $filters
     */
    private function exportRequestLogs($handle, string $format, array $filters): int
    {
        $headers = [
            'id', 'request_id', 'method', 'path', 'response_status', 'response_time_ms',
            'route', 'upstream', 'target_url', 'api_client', 'attempts', 'failover_executed',
            'error', 'ip_address', 'created_at',
        ];

        $query = $this->requestLogAnalytics->query($filters)->orderByDesc('gateway_request_logs.id');

        return $this->streamRows($handle, $format, $headers, $query, function ($log): array {
            return [
                'id' => $log->id,
                'request_id' => $log->request_id,
                'method' => $log->method,
                'path' => $log->path,
                'response_status' => $log->response_status,
                'response_time_ms' => $log->response_time_ms,
                'route' => $log->route?->name,
                'upstream' => $log->upstream?->name,
                'target_url' => $log->target_url,
                'api_client' => $log->client?->name,
                'attempts' => $log->attempts,
                'failover_executed' => $log->failover_executed,
                'error' => $log->error,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->toIso8601String(),
            ];
        });
    }

    /**
     * @param  resource  $handle
     * @param  array<string, mixed>  $filters
     */
    private function exportAuditLogs($handle, string $format, array $filters): int
    {
        $headers = ['id', 'user_name', 'user_email', 'action', 'resource_type', 'resource_id', 'metadata', 'created_at'];

        $query = AuditLog::query()
            ->with('user:id,name,email')
            ->when(trim((string) ($filters['dateFrom'] ?? '')) !== '', fn (Builder $q) => $q->where('created_at', '>=', $filters['dateFrom']))
            ->when(trim((string) ($filters['dateTo'] ?? '')) !== '', fn (Builder $q) => $q->where('created_at', '<=', $filters['dateTo']))
            ->when(trim((string) ($filters['user'] ?? '')) !== '', function (Builder $q) use ($filters): void {
                $value = trim((string) $filters['user']);
                $q->whereHas('user', fn (Builder $u) => $u->where('name', 'like', '%'.$value.'%')->orWhere('email', 'like', '%'.$value.'%'));
            })
            ->when(trim((string) ($filters['action'] ?? '')) !== '', fn (Builder $q) => $q->where('action', 'like', '%'.trim((string) $filters['action']).'%'))
            ->when(trim((string) ($filters['resourceType'] ?? '')) !== '', fn (Builder $q) => $q->where('resource_type', trim((string) $filters['resourceType'])))
            ->orderByDesc('id');

        return $this->streamRows($handle, $format, $headers, $query, function (AuditLog $log) use ($format): array {
            $metadata = $this->sanitizeMetadata($log->metadata ?? []);

            return [
                'id' => $log->id,
                'user_name' => $log->user?->name,
                'user_email' => $log->user?->email,
                'action' => $log->action,
                'resource_type' => $log->resource_type,
                'resource_id' => $log->resource_id,
                'metadata' => $format === 'csv' ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : $metadata,
                'created_at' => $log->created_at?->toIso8601String(),
            ];
        });
    }

    /**
     * @param  resource  $handle
     * @param  array<string, mixed>  $filters
     */
    private function exportRoutes($handle, string $format, array $filters): int
    {
        $headers = [
            'id', 'name', 'path', 'methods', 'upstream', 'rate_limit_policy',
            'strip_prefix', 'require_api_key', 'is_active', 'created_at', 'updated_at',
        ];

        $query = GatewayRoute::query()
            ->with(['upstream:id,name', 'rateLimitPolicy:id,name'])
            ->when(trim((string) ($filters['search'] ?? '')) !== '', function (Builder $q) use ($filters): void {
                $term = '%'.trim((string) $filters['search']).'%';
                $q->where(fn (Builder $sub) => $sub->where('name', 'like', $term)->orWhere('path', 'like', $term));
            })
            ->when(trim((string) ($filters['method'] ?? '')) !== '', function (Builder $q) use ($filters): void {
                $q->whereJsonContains('methods', strtoupper(trim((string) $filters['method'])));
            })
            ->when(($filters['upstreamId'] ?? '') !== '' && ctype_digit((string) $filters['upstreamId']), fn (Builder $q) => $q->where('upstream_id', (int) $filters['upstreamId']))
            ->when(($filters['isActive'] ?? '') === '1', fn (Builder $q) => $q->where('is_active', true))
            ->when(($filters['isActive'] ?? '') === '0', fn (Builder $q) => $q->where('is_active', false))
            ->orderBy('path');

        return $this->streamRows($handle, $format, $headers, $query, function (GatewayRoute $route) use ($format): array {
            $methods = $route->methods ?? [];

            return [
                'id' => $route->id,
                'name' => $route->name,
                'path' => $route->path,
                'methods' => $format === 'csv' ? implode('|', $methods) : $methods,
                'upstream' => $route->upstream?->name,
                'rate_limit_policy' => $route->rateLimitPolicy?->name,
                'strip_prefix' => $route->strip_prefix,
                'require_api_key' => $route->require_api_key,
                'is_active' => $route->is_active,
                'created_at' => $route->created_at?->toIso8601String(),
                'updated_at' => $route->updated_at?->toIso8601String(),
            ];
        });
    }

    /**
     * @param  resource  $handle
     * @param  array<int, string>  $headers
     */
    private function streamRows($handle, string $format, array $headers, Builder $query, callable $mapper): int
    {
        $count = 0;

        if ($format === 'csv') {
            fputcsv($handle, $headers);
            foreach ($query->cursor() as $record) {
                $row = $mapper($record);
                $values = [];
                foreach ($headers as $column) {
                    $value = $row[$column] ?? '';
                    if (is_bool($value)) {
                        $value = $value ? 'true' : 'false';
                    }
                    $values[] = is_scalar($value) ? (string) $value : '';
                }
                fputcsv($handle, $values);
                $count++;
            }

            return $count;
        }

        fwrite($handle, '[');
        foreach ($query->cursor() as $record) {
            if ($count > 0) {
                fwrite($handle, ',');
            }
            fwrite($handle, json_encode($mapper($record), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $count++;
        }
        fwrite($handle, ']');

        return $count;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function sanitizeMetadata(array $metadata): array
    {
        foreach (['password', 'secret', 'token', 'api_key', 'webhook_url', 'authorization'] as $sensitive) {
            if (array_key_exists($sensitive, $metadata)) {
                $metadata[$sensitive] = '[REDACTED]';
            }
        }

        return $metadata;
    }
}
