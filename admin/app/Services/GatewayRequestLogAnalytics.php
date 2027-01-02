<?php

namespace App\Services;

use App\Models\GatewayRequestLog;
use Illuminate\Database\Eloquent\Builder;

class GatewayRequestLogAnalytics
{
    public function query(array $filters = []): Builder
    {
        $query = GatewayRequestLog::query()
            ->with(['route:id,name,path', 'upstream:id,name', 'client:id,name'])
            ->when(trim((string) ($filters['requestId'] ?? '')) !== '', fn (Builder $q) => $q->where('request_id', 'like', '%'.trim($filters['requestId']).'%'))
            ->when(($filters['method'] ?? '') !== '', fn (Builder $q) => $q->where('method', strtoupper($filters['method'])))
            ->when(($filters['status'] ?? '') !== '', function (Builder $q) use ($filters) {
                $status = (int) $filters['status'];
                if ($status >= 100 && $status <= 599) {
                    $q->where('response_status', $status);
                }
            })
            ->when(($filters['route'] ?? '') !== '', function (Builder $q) use ($filters) {
                $value = trim($filters['route']);
                $q->where(function (Builder $routeQuery) use ($value) {
                    $routeQuery->whereHas('route', fn (Builder $r) => $r->where('name', 'like', '%'.$value.'%')->orWhere('path', 'like', '%'.$value.'%'))
                        ->orWhere('route_id', ctype_digit($value) ? (int) $value : -1);
                });
            })
            ->when(($filters['upstream'] ?? '') !== '', function (Builder $q) use ($filters) {
                $value = trim($filters['upstream']);
                $q->where(function (Builder $upstreamQuery) use ($value) {
                    $upstreamQuery->whereHas('upstream', fn (Builder $u) => $u->where('name', 'like', '%'.$value.'%'))
                        ->orWhere('upstream_id', ctype_digit($value) ? (int) $value : -1);
                });
            })
            ->when(trim((string) ($filters['target'] ?? '')) !== '', function (Builder $q) use ($filters) {
                $value = trim($filters['target']);
                $q->where(function (Builder $targetQuery) use ($value) {
                    $targetQuery->where('target_url', 'like', '%'.$value.'%')
                        ->orWhereHas('failoverEvents', fn (Builder $event) => $event->where('alternate_target_url', 'like', '%'.$value.'%'));
                });
            })
            ->when(($filters['apiClient'] ?? '') !== '', function (Builder $q) use ($filters) {
                $value = trim($filters['apiClient']);
                $q->whereHas('client', fn (Builder $c) => $c->where('name', 'like', '%'.$value.'%'))
                    ->when(ctype_digit($value), fn (Builder $c) => $c->orWhere('api_client_id', (int) $value));
            })
            ->when(($filters['dateFrom'] ?? '') !== '', fn (Builder $q) => $q->where('gateway_request_logs.created_at', '>=', $filters['dateFrom']))
            ->when(($filters['dateTo'] ?? '') !== '', fn (Builder $q) => $q->where('gateway_request_logs.created_at', '<=', $filters['dateTo']))
            ->when(! empty($filters['onlyErrors']), fn (Builder $q) => $q->where('response_status', '>=', 400))
            ->when(! empty($filters['onlyFailover']), fn (Builder $q) => $q->whereHas('failoverEvents', fn (Builder $event) => $event->where('event_type', 'failover_executed')));

        return $query;
    }

    public function metrics(array $filters = []): array
    {
        $base = $this->query($filters);
        $total = (clone $base)->count();
        $errors = (clone $base)->where('response_status', '>=', 400)->count();
        $successes = (clone $base)->whereBetween('response_status', [200, 399])->count();
        $average = $total > 0 ? (float) (clone $base)->avg('response_time_ms') : 0.0;
        $failovers = (clone $base)->whereHas('failoverEvents', fn (Builder $event) => $event->where('event_type', 'failover_executed'))->count();
        $latencies = (clone $base)->whereNotNull('response_time_ms')->orderBy('response_time_ms')->pluck('response_time_ms')->values();

        return [
            'total' => $total,
            'successes' => $successes,
            'errors' => $errors,
            'error_rate' => $total > 0 ? round($errors / $total * 100, 2) : 0.0,
            'average_latency_ms' => $total > 0 ? (int) round($average) : 0,
            'p50_latency_ms' => $latencies->isNotEmpty() ? (int) $latencies->get($this->percentileIndex($latencies->count(), 50)) : null,
            'p95_latency_ms' => $latencies->isNotEmpty() ? (int) $latencies->get($this->percentileIndex($latencies->count(), 95)) : null,
            'p99_latency_ms' => $latencies->isNotEmpty() ? (int) $latencies->get($this->percentileIndex($latencies->count(), 99)) : null,
            'failovers' => $failovers,
        ];
    }

    public function timeSeries(array $filters = [], int $bucketSeconds = 3600): array
    {
        $query = $this->query($filters);
        $driver = $query->getConnection()->getDriverName();
        $interval = $this->bucketInterval($bucketSeconds);
        [$expression, $bindings] = match ($driver) {
            'pgsql' => match ($interval) {
                'minute' => ["date_trunc('minute', gateway_request_logs.created_at)", []],
                'day' => ["date_trunc('day', gateway_request_logs.created_at)", []],
                'month' => ["date_trunc('month', gateway_request_logs.created_at)", []],
                default => ["date_trunc('hour', gateway_request_logs.created_at)", []],
            },
            'mysql', 'mariadb' => match ($interval) {
                'minute' => ["DATE_FORMAT(gateway_request_logs.created_at, '%Y-%m-%d %H:%i:00')", []],
                'day' => ['DATE(gateway_request_logs.created_at)', []],
                'month' => ["DATE_FORMAT(gateway_request_logs.created_at, '%Y-%m-01')", []],
                default => ["DATE_FORMAT(gateway_request_logs.created_at, '%Y-%m-%d %H:00:00')", []],
            },
            default => match ($interval) {
                'minute' => ["strftime('%Y-%m-%dT%H:%M:00Z', gateway_request_logs.created_at)", []],
                'day' => ["strftime('%Y-%m-%dT00:00:00Z', gateway_request_logs.created_at)", []],
                'month' => ["strftime('%Y-%m-01T00:00:00Z', gateway_request_logs.created_at)", []],
                default => ["strftime('%Y-%m-%dT%H:00:00Z', gateway_request_logs.created_at)", []],
            },
        };

        $rows = $query->toBase()
            ->selectRaw($expression.' as bucket', $bindings)
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when response_status >= 400 then 1 else 0 end) as errors')
            ->selectRaw("sum(case when exists (select 1 from incident_events where incident_events.request_id = gateway_request_logs.request_id and incident_events.event_type = 'failover_executed') then 1 else 0 end) as failovers")
            ->groupByRaw($expression, $bindings)
            ->orderByRaw($expression, $bindings)
            ->get();

        return $rows->map(fn ($row) => [
            'bucket' => (string) $row->bucket,
            'total' => (int) $row->total,
            'errors' => (int) $row->errors,
            'failovers' => (int) $row->failovers,
        ])->all();
    }

    private function bucketInterval(int $bucketSeconds): string
    {
        if ($bucketSeconds <= 300) {
            return 'minute';
        }
        if ($bucketSeconds <= 3600) {
            return 'hour';
        }
        if ($bucketSeconds < 2592000) {
            return 'day';
        }

        return 'month';
    }

    public function httpCodes(array $filters = []): array
    {
        return $this->query($filters)
            ->toBase()
            ->selectRaw('floor(gateway_request_logs.response_status / 100) * 100 as code')
            ->selectRaw('count(*) as total')
            ->groupByRaw('floor(gateway_request_logs.response_status / 100) * 100')
            ->orderByRaw('floor(gateway_request_logs.response_status / 100) * 100')
            ->get()
            ->map(fn ($row) => ['code' => (int) $row->code, 'total' => (int) $row->total])
            ->all();
    }

    public function methods(array $filters = []): array
    {
        return $this->query($filters)
            ->toBase()
            ->selectRaw('method')
            ->selectRaw('count(*) as total')
            ->groupBy('method')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['method' => (string) $row->method, 'total' => (int) $row->total])
            ->all();
    }

    public function upstreams(array $filters = []): array
    {
        return $this->query($filters)
            ->join('upstreams', 'upstreams.id', '=', 'gateway_request_logs.upstream_id')
            ->toBase()
            ->selectRaw('upstreams.name')
            ->selectRaw('count(*) as total')
            ->groupBy('upstreams.id', 'upstreams.name')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($row) => ['name' => (string) $row->name, 'total' => (int) $row->total])
            ->all();
    }

    public function targets(array $filters = []): array
    {
        $rows = $this->query($filters)
            ->whereNotNull('gateway_request_logs.target_url')
            ->toBase()
            ->selectRaw('gateway_request_logs.target_url')
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when gateway_request_logs.response_status >= 400 then 1 else 0 end) as errors')
            ->selectRaw('round(avg(gateway_request_logs.response_time_ms), 2) as average_latency_ms')
            ->groupBy('gateway_request_logs.target_url')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        return $rows->map(fn ($row) => [
            'target_url' => (string) $row->target_url,
            'total' => (int) $row->total,
            'errors' => (int) $row->errors,
            'average_latency_ms' => (int) round((float) $row->average_latency_ms),
        ])->all();
    }

    /**
     * Per-API-Client consumption aggregated by internal api_client_id only.
     *
     * @return array<int, array<string, mixed>>
     */
    public function clients(array $filters = []): array
    {
        $rows = $this->query($filters)
            ->whereNotNull('gateway_request_logs.api_client_id')
            ->join('api_clients', 'api_clients.id', '=', 'gateway_request_logs.api_client_id')
            ->toBase()
            ->selectRaw('api_clients.id as api_client_id')
            ->selectRaw('api_clients.name as client_name')
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when gateway_request_logs.response_status < 400 then 1 else 0 end) as successes')
            ->selectRaw('sum(case when gateway_request_logs.response_status >= 400 then 1 else 0 end) as errors')
            ->selectRaw("sum(case when coalesce(gateway_request_logs.block_reason, '') <> '' then 1 else 0 end) as blocked_total")
            ->selectRaw("sum(case when gateway_request_logs.block_reason = 'authorization_denied' then 1 else 0 end) as authorization_denied_total")
            ->selectRaw("sum(case when gateway_request_logs.block_reason in ('rate_limit_exceeded', 'target_rate_limit_exceeded') then 1 else 0 end) as rate_limited_total")
            ->selectRaw('round(avg(gateway_request_logs.response_time_ms), 2) as average_latency_ms')
            ->groupBy('api_clients.id', 'api_clients.name')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        return $rows->map(fn ($row) => [
            'api_client_id' => (int) $row->api_client_id,
            'client_name' => (string) $row->client_name,
            'total' => (int) $row->total,
            'successes' => (int) $row->successes,
            'errors' => (int) $row->errors,
            'blocked_total' => (int) $row->blocked_total,
            'authorization_denied_total' => (int) $row->authorization_denied_total,
            'rate_limited_total' => (int) $row->rate_limited_total,
            'average_latency_ms' => (int) round((float) $row->average_latency_ms),
        ])->all();
    }

    private function percentileIndex(int $count, int $percentile): int
    {
        if ($count === 0) {
            return 0;
        }

        $index = (int) ceil(($percentile / 100) * $count) - 1;

        return max(0, min($count - 1, $index));
    }
}
