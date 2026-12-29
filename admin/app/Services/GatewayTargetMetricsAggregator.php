<?php

namespace App\Services;

use App\Models\GatewayRequestLog;
use App\Models\GatewayTargetMetric;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GatewayTargetMetricsAggregator
{
    public function aggregate(Carbon $from, Carbon $to): int
    {
        $retentionDays = max(1, (int) config('gogate.target_metrics_retention_days', 30));
        GatewayTargetMetric::query()
            ->where('bucket_at', '<', now()->subDays($retentionDays))
            ->delete();
        $logs = GatewayRequestLog::query()
            ->where('created_at', '>=', $from)
            ->where('created_at', '<=', $to)
            ->whereNotNull('target_url')
            ->orderBy('created_at')
            ->get([
                'target_id',
                'upstream_id',
                'route_id',
                'target_url',
                'response_status',
                'response_time_ms',
                'attempts',
                'failover_executed',
                'error',
            ]);

        if ($logs->isEmpty()) {
            return 0;
        }

        $groups = [];
        foreach ($logs as $log) {
            $bucket = $log->created_at instanceof \DateTimeInterface
                ? $log->created_at->copy()->startOfHour()
                : Carbon::parse($log->created_at)->startOfHour();
            $key = implode('|', [
                $bucket->format('Y-m-d H:00:00'),
                (string) ($log->target_id ?? ''),
                (string) ($log->upstream_id ?? ''),
                (string) ($log->route_id ?? ''),
                $log->target_url,
            ]);

            $groups[$key] ??= [
                'bucket_at' => $bucket,
                'target_id' => $log->target_id,
                'upstream_id' => $log->upstream_id,
                'route_id' => $log->route_id,
                'target_url' => $log->target_url,
                'latencies' => [],
                'requests_total' => 0,
                'successes' => 0,
                'errors' => 0,
                'timeout_count' => 0,
                'connection_failure_count' => 0,
                'failover_attempt_count' => 0,
            ];

            $group = &$groups[$key];
            $group['requests_total']++;
            $group['latencies'][] = max(0, (int) $log->response_time_ms);
            if ((int) $log->response_status >= 400) {
                $group['errors']++;
            } else {
                $group['successes']++;
            }
            if ($log->failover_executed) {
                $group['failover_attempt_count'] += max(1, (int) $log->attempts - 1);
            }
            $error = strtolower((string) $log->error);
            if (str_contains($error, 'timeout') || str_contains($error, 'deadline')) {
                $group['timeout_count']++;
            }
            if (str_contains($error, 'connection') || str_contains($error, 'dial') || str_contains($error, 'refused')) {
                $group['connection_failure_count']++;
            }
            unset($group);
        }

        $firstBucket = collect($groups)->min(fn (array $group) => $group['bucket_at']->getTimestamp());
        $lastBucket = collect($groups)->max(fn (array $group) => $group['bucket_at']->getTimestamp());
        if ($firstBucket !== null && $lastBucket !== null) {
            GatewayTargetMetric::query()
                ->where('bucket_at', '>=', Carbon::createFromTimestamp((int) $firstBucket))
                ->where('bucket_at', '<=', Carbon::createFromTimestamp((int) $lastBucket)->endOfHour())
                ->delete();
        }

        DB::transaction(function () use ($groups): void {
            foreach ($groups as $group) {
                sort($group['latencies']);
                $latencies = $group['latencies'];
                $count = count($latencies);
                $sum = array_sum($latencies);
                GatewayTargetMetric::query()->create([
                    'bucket_at' => $group['bucket_at'],
                    'target_id' => $group['target_id'],
                    'upstream_id' => $group['upstream_id'],
                    'route_id' => $group['route_id'],
                    'target_url' => $group['target_url'],
                    'requests_total' => $group['requests_total'],
                    'successes' => $group['successes'],
                    'errors' => $group['errors'],
                    'average_latency_ms' => $count > 0 ? (int) round($sum / $count) : 0,
                    'minimum_latency_ms' => $count > 0 ? $latencies[0] : 0,
                    'maximum_latency_ms' => $count > 0 ? $latencies[$count - 1] : 0,
                    'p50_latency_ms' => $this->percentile($latencies, 50),
                    'p95_latency_ms' => $this->percentile($latencies, 95),
                    'p99_latency_ms' => $this->percentile($latencies, 99),
                    'timeout_count' => $group['timeout_count'],
                    'connection_failure_count' => $group['connection_failure_count'],
                    'failover_attempt_count' => $group['failover_attempt_count'],
                ]);
            }
        });

        return count($groups);
    }

    private function percentile(array $values, int $percentile): int
    {
        $count = count($values);
        if ($count === 0) {
            return 0;
        }

        $index = (int) ceil(($percentile / 100) * $count) - 1;

        return (int) $values[max(0, min($count - 1, $index))];
    }
}
