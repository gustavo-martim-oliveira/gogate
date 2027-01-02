<?php

namespace App\Services;

use App\Models\GatewayClientMetric;
use App\Models\GatewayRequestLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates per-API-Client consumption strictly from the internal api_client_id
 * recorded in gateway request logs. API keys, tokens, and IP addresses are never
 * used as aggregation dimensions or stored in client metrics.
 */
class GatewayClientMetricsAggregator
{
    public function aggregate(Carbon $from, Carbon $to): int
    {
        $retentionDays = max(1, (int) config('gogate.client_metrics_retention_days', 30));
        GatewayClientMetric::query()
            ->where('bucket_at', '<', now()->subDays($retentionDays))
            ->delete();

        $logs = GatewayRequestLog::query()
            ->where('created_at', '>=', $from)
            ->where('created_at', '<=', $to)
            ->whereNotNull('api_client_id')
            ->orderBy('created_at')
            ->get(['api_client_id', 'created_at', 'response_status', 'response_time_ms', 'block_reason']);

        if ($logs->isEmpty()) {
            return 0;
        }

        $groups = [];
        foreach ($logs as $log) {
            $bucket = $log->created_at instanceof \DateTimeInterface
                ? $log->created_at->copy()->startOfHour()
                : Carbon::parse($log->created_at)->startOfHour();
            $clientId = (int) $log->api_client_id;
            $key = $bucket->format('Y-m-d H:00:00').'|'.$clientId;

            $groups[$key] ??= [
                'bucket_at' => $bucket,
                'api_client_id' => $clientId,
                'latencies' => [],
                'requests_total' => 0,
                'successes' => 0,
                'errors' => 0,
                'blocked_total' => 0,
            ];

            $group = &$groups[$key];
            $group['requests_total']++;
            $group['latencies'][] = max(0, (int) $log->response_time_ms);
            if ((int) $log->response_status >= 400) {
                $group['errors']++;
            } else {
                $group['successes']++;
            }
            if (is_string($log->block_reason) && trim($log->block_reason) !== '') {
                $group['blocked_total']++;
            }
            unset($group);
        }

        $rows = [];
        foreach ($groups as $group) {
            sort($group['latencies']);
            $latencies = $group['latencies'];
            $count = count($latencies);
            $rows[] = [
                'bucket_at' => $group['bucket_at'],
                'api_client_id' => $group['api_client_id'],
                'requests_total' => $group['requests_total'],
                'successes' => $group['successes'],
                'errors' => $group['errors'],
                'blocked_total' => $group['blocked_total'],
                'average_latency_ms' => $count > 0 ? (int) round(array_sum($latencies) / $count) : 0,
                'p95_latency_ms' => $count > 0 ? $latencies[max(0, min($count - 1, (int) ceil(0.95 * $count) - 1))] : 0,
            ];
        }

        DB::transaction(function () use ($rows): void {
            GatewayClientMetric::query()->upsert(
                $rows,
                ['bucket_at', 'api_client_id'],
                ['requests_total', 'successes', 'errors', 'blocked_total', 'average_latency_ms', 'p95_latency_ms'],
            );
        });

        return count($rows);
    }
}
