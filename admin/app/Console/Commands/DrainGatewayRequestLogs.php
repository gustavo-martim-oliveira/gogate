<?php

namespace App\Console\Commands;

use App\Events\GatewayOperationEvent;
use App\Models\GatewayRequestLog;
use App\Services\GatewayClientMetricsAggregator;
use App\Services\GatewayTargetMetricsAggregator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use JsonException;
use Throwable;

class DrainGatewayRequestLogs extends Command
{
    protected $signature = 'gogate:drain-request-logs {--limit=500 : Maximum request summaries to drain}';

    protected $description = 'Drain gateway request summaries from Redis into the request log history';

    public function handle(
        GatewayTargetMetricsAggregator $targetMetricsAggregator,
        GatewayClientMetricsAggregator $clientMetricsAggregator,
    ): int {
        $limit = max(1, min(5000, (int) $this->option('limit')));
        $drained = 0;

        for ($index = 0; $index < $limit; $index++) {
            $raw = Redis::connection()->rPop('gogate:gateway-request-logs');
            if (! is_string($raw) || $raw === '') {
                break;
            }

            try {
                $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($payload)) {
                    Redis::connection()->lPush('gogate:gateway-request-logs:dead-letter', $raw);

                    continue;
                }
                $requestId = substr((string) ($payload['request_id'] ?? ''), 0, 64);
                if ($requestId === '') {
                    Redis::connection()->lPush('gogate:gateway-request-logs:dead-letter', $raw);

                    continue;
                }

                $routeId = $this->existingIntegerId('gateway_routes', $payload['route_id'] ?? null);
                $upstreamId = $this->existingIntegerId('upstreams', $payload['upstream_id'] ?? null);
                $apiClientId = $this->existingIntegerId('api_clients', $payload['api_client_id'] ?? null);
                $remoteAddress = (string) ($payload['ip_address'] ?? '');
                $ipAddress = str_contains($remoteAddress, ':')
                    ? preg_replace('/:\d+$/', '', $remoteAddress)
                    : $remoteAddress;

                $requestLog = GatewayRequestLog::query()->updateOrCreate([
                    'request_id' => $requestId,
                ], [
                    'request_id' => substr((string) ($payload['request_id'] ?? ''), 0, 64),
                    'route_id' => $routeId,
                    'upstream_id' => $upstreamId,
                    'api_client_id' => $apiClientId,
                    'target_id' => $this->existingIntegerId('upstream_targets', $payload['target_id'] ?? null),
                    'target_url' => substr((string) ($payload['target_url'] ?? ''), 0, 500) ?: null,
                    'method' => substr((string) ($payload['method'] ?? 'UNKNOWN'), 0, 10),
                    'path' => substr((string) ($payload['path'] ?? '/'), 0, 500),
                    'response_status' => (int) ($payload['response_status'] ?? 0),
                    'block_reason' => $this->normalizeBlockReason($payload['block_reason'] ?? null),
                    'response_time_ms' => max(0, (int) ($payload['response_time_ms'] ?? 0)),
                    'attempts' => max(1, (int) ($payload['attempts'] ?? 1)),
                    'failover_executed' => (bool) ($payload['failover_executed'] ?? false),
                    'error' => substr((string) ($payload['error'] ?? ''), 0, 5000) ?: null,
                    'ip_address' => substr($ipAddress ?: '', 0, 45) ?: null,
                    'created_at' => now(),
                ]);
                if ($requestLog->wasRecentlyCreated) {
                    $drained++;
                }
            } catch (JsonException $exception) {
                Redis::connection()->lPush('gogate:gateway-request-logs:dead-letter', $raw);
                $this->warn('Moved malformed gateway request summary to dead-letter: '.$exception->getMessage());
            } catch (Throwable $exception) {
                Redis::connection()->lPush('gogate:gateway-request-logs', $raw);
                $this->error('Gateway request summary remains queued for retry: '.$exception->getMessage());
                break;
            }
        }

        $aggregated = $targetMetricsAggregator->aggregate(now()->subHours(25), now());
        $clientBuckets = $clientMetricsAggregator->aggregate(now()->subHours(25), now());
        $retentionDays = max(1, (int) config('gogate.request_log_retention_days', 30));
        GatewayRequestLog::query()
            ->where('created_at', '<', now()->subDays($retentionDays))
            ->delete();

        $this->info("Drained {$drained} gateway request summaries; aggregated {$aggregated} target metric buckets and {$clientBuckets} client metric buckets.");

        if ($drained > 0) {
            event(new GatewayOperationEvent(
                'gateway_request_logs.refreshed',
                'gateway_request_log',
                null,
                ['drained' => $drained],
            ));
        }

        return self::SUCCESS;
    }

    private function normalizeBlockReason(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $reason = strtolower(trim($value));
        if ($reason === '') {
            return null;
        }
        if (! preg_match('/^[a-z0-9_]{1,40}$/', $reason)) {
            return 'blocked';
        }

        return $reason;
    }

    private function existingIntegerId(string $table, mixed $value): ?int
    {
        $id = is_numeric($value) ? (int) $value : null;
        if ($id === null || $id < 1) {
            return null;
        }

        return GatewayRequestLog::query()->getConnection()
            ->table($table)
            ->where('id', $id)
            ->exists() ? $id : null;
    }
}
