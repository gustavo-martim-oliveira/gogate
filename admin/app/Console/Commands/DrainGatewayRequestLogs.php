<?php

namespace App\Console\Commands;

use App\Events\GatewayOperationEvent;
use App\Models\GatewayRequestLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Throwable;

class DrainGatewayRequestLogs extends Command
{
    protected $signature = 'gogate:drain-request-logs {--limit=500 : Maximum request summaries to drain}';

    protected $description = 'Drain gateway request summaries from Redis into the request log history';

    public function handle(): int
    {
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
                    continue;
                }

                $routeId = $this->existingIntegerId('gateway_routes', $payload['route_id'] ?? null);
                $upstreamId = $this->existingIntegerId('upstreams', $payload['upstream_id'] ?? null);
                $apiClientId = $this->existingIntegerId('api_clients', $payload['api_client_id'] ?? null);
                $remoteAddress = (string) ($payload['ip_address'] ?? '');
                $ipAddress = str_contains($remoteAddress, ':')
                    ? preg_replace('/:\d+$/', '', $remoteAddress)
                    : $remoteAddress;

                GatewayRequestLog::query()->create([
                    'request_id' => substr((string) ($payload['request_id'] ?? ''), 0, 64),
                    'route_id' => $routeId,
                    'upstream_id' => $upstreamId,
                    'api_client_id' => $apiClientId,
                    'method' => substr((string) ($payload['method'] ?? 'UNKNOWN'), 0, 10),
                    'path' => substr((string) ($payload['path'] ?? '/'), 0, 500),
                    'response_status' => (int) ($payload['response_status'] ?? 0),
                    'response_time_ms' => max(0, (int) ($payload['response_time_ms'] ?? 0)),
                    'ip_address' => substr($ipAddress ?: '', 0, 45) ?: null,
                    'created_at' => now(),
                ]);
                $drained++;
            } catch (Throwable $exception) {
                $this->warn('Discarding invalid gateway request summary: '.$exception->getMessage());
            }
        }

        $this->info("Drained {$drained} gateway request summaries.");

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
