<?php

namespace App\Livewire\Dashboard;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\ApiClient;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\GatewayClientMetric;
use App\Models\GatewayRequestLog;
use App\Models\GatewayRoute;
use App\Models\GatewayTargetMetric;
use App\Models\Incident;
use App\Models\IncidentEvent;
use App\Models\RateLimitPolicy;
use App\Models\Upstream;
use App\Models\UpstreamTarget;
use App\Services\GatewayRequestLogAnalytics;
use App\Services\PostgresMonitor;
use App\Services\RedisMonitor;
use App\Services\ReverbMonitor;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Http;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('GoGate')]
class SystemOverview extends Component
{
    use AuthorizesAdminActions;

    public string $period = '24h';

    public string $upstreamFilter = '';

    public string $routeFilter = '';

    public string $targetFilter = '';

    public string $statusFilter = '';

    public string $clientFilter = '';

    public function mount(): void
    {
        $this->authorizePermission('dashboard.view');
    }

    #[On('gogate-operation')]
    public function refreshForOperation(): void
    {
        $this->authorizePermission('dashboard.view');
    }

    #[On('gogate-incident-alert')]
    public function refreshForIncident(): void
    {
        $this->authorizePermission('dashboard.view');
    }

    public function clearFilters(): void
    {
        $this->authorizePermission('dashboard.view');
        $this->upstreamFilter = '';
        $this->routeFilter = '';
        $this->targetFilter = '';
        $this->statusFilter = '';
        $this->clientFilter = '';
    }

    public function render(
        RedisMonitor $redisMonitor,
        PostgresMonitor $postgresMonitor,
        ReverbMonitor $reverbMonitor,
        GatewayRequestLogAnalytics $requestLogAnalytics,
    ): View {
        $this->authorizePermission('dashboard.view');

        $minutes = match ($this->period) {
            '15m' => 15,
            '1h' => 60,
            '7d' => 60 * 24 * 7,
            default => 60 * 24,
        };
        $since = now()->subMinutes($minutes);
        $recentRequests = GatewayRequestLog::query()->where('created_at', '>=', $since);
        if ($this->upstreamFilter !== '') {
            $recentRequests->where('upstream_id', (int) $this->upstreamFilter);
        }
        if ($this->routeFilter !== '') {
            $recentRequests->where('route_id', (int) $this->routeFilter);
        }
        if ($this->targetFilter !== '') {
            $recentRequests->where('target_url', 'like', '%'.$this->targetFilter.'%');
        }
        if (ctype_digit($this->statusFilter)) {
            $recentRequests->where('response_status', (int) $this->statusFilter);
        }
        if (ctype_digit($this->clientFilter)) {
            $recentRequests->where('api_client_id', (int) $this->clientFilter);
        }
        $totalRecent = (clone $recentRequests)->count();
        $errorsRecent = (clone $recentRequests)->where('response_status', '>=', 400)->count();
        $successRecent = $totalRecent - $errorsRecent;
        $perMinute = $minutes > 0 ? round($totalRecent / $minutes, 2) : 0;
        $latencyRows = (clone $recentRequests)->whereNotNull('response_time_ms')->orderBy('response_time_ms')->pluck('response_time_ms')->values();
        $p95 = $latencyRows->isNotEmpty() ? (int) $latencyRows->get((int) floor(($latencyRows->count() - 1) * 0.95)) : null;
        $p99 = $latencyRows->isNotEmpty() ? (int) $latencyRows->get((int) floor(($latencyRows->count() - 1) * 0.99)) : null;

        $httpCodes = (clone $recentRequests)
            ->selectRaw('floor(gateway_request_logs.response_status / 100) * 100 as code, count(*) as total')
            ->groupByRaw('floor(gateway_request_logs.response_status / 100) * 100')
            ->orderBy('code')
            ->pluck('total', 'code')
            ->all();

        $requestsByRoute = (clone $recentRequests)
            ->selectRaw('coalesce(route_id, 0) as route_id, count(*) as total')
            ->groupBy('route_id')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $requestsByUpstream = (clone $recentRequests)
            ->selectRaw('coalesce(upstream_id, 0) as upstream_id, count(*) as total')
            ->groupBy('upstream_id')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $gatewayHealth = ['status' => 'UNKNOWN', 'latency_ms' => null, 'error' => null];
        $gatewayUrl = (string) config('services.gateway.public_url', 'http://gateway:8080');
        try {
            $gatewayStarted = hrtime(true);
            $gatewayResponse = Http::timeout(2)->get(rtrim($gatewayUrl, '/').'/health');
            $gatewayHealth = [
                'status' => $gatewayResponse->successful() ? 'ONLINE' : 'DEGRADED',
                'latency_ms' => round((hrtime(true) - $gatewayStarted) / 1_000_000, 2),
                'error' => $gatewayResponse->successful() ? null : 'HTTP '.$gatewayResponse->status(),
            ];
        } catch (\Throwable $exception) {
            $gatewayHealth['status'] = 'OFFLINE';
            $gatewayHealth['error'] = $exception->getMessage();
        }

        $redisMetrics = $redisMonitor->snapshot();
        $postgresMetrics = $postgresMonitor->snapshot();
        $reverbMetrics = $reverbMonitor->snapshot();
        $analyticsFilters = [
            'upstream' => $this->upstreamFilter,
            'route' => $this->routeFilter,
            'target' => $this->targetFilter,
            'status' => $this->statusFilter,
            'dateFrom' => $since->toIso8601String(),
            'dateTo' => now()->toIso8601String(),
        ];
        if (ctype_digit($this->clientFilter)) {
            $analyticsFilters['apiClient'] = $this->clientFilter;
        }

        return view('livewire.dashboard.system-overview', [
            'stats' => [
                'routes' => GatewayRoute::query()->where('is_active', true)->count(),
                'routes_total' => GatewayRoute::query()->count(),
                'upstreams' => Upstream::query()->where('is_active', true)->count(),
                'healthy_targets' => UpstreamTarget::query()->where('is_healthy', true)->count(),
                'unhealthy_targets' => UpstreamTarget::query()->where('is_healthy', false)->count(),
                'clients' => ApiClient::query()->where('is_active', true)->count(),
                'api_keys' => ApiKey::query()->where('is_active', true)->count(),
                'rate_limits' => RateLimitPolicy::query()->where('is_active', true)->count(),
                'requests' => GatewayRequestLog::query()->count(),
                'request_errors' => GatewayRequestLog::query()->where('response_status', '>=', 400)->count(),
                'average_latency_ms' => (int) round((float) GatewayRequestLog::query()->avg('response_time_ms')),
                'incidents_open' => Incident::query()->whereIn('status', ['OPEN', 'INVESTIGATING'])->count(),
                'failovers' => Incident::query()->where('occurrence_type', 'failover_executed')->count(),
                'failover_successes' => IncidentEvent::query()->where('event_type', 'failover_executed')->where('result', 'success')->count(),
                'circuit_breakers_open' => Incident::query()->where('occurrence_type', 'circuit_breaker_open')->whereIn('status', ['OPEN', 'INVESTIGATING'])->count(),
                'recent_requests' => $totalRecent,
                'requests_per_minute' => $perMinute,
                'recent_successes' => $successRecent,
                'recent_errors' => $errorsRecent,
                'blocked_requests' => (clone $recentRequests)->whereNotNull('block_reason')->count(),
                'error_rate' => $totalRecent > 0 ? round($errorsRecent / $totalRecent * 100, 2) : 0,
                'average_latency_recent_ms' => $latencyRows->isNotEmpty() ? (int) round($latencyRows->avg()) : 0,
                'p95_latency_ms' => $p95,
                'p99_latency_ms' => $p99,
            ],
            'httpCodes' => $httpCodes,
            'requestsByRoute' => $requestsByRoute,
            'requestsByUpstream' => $requestsByUpstream,
            'trafficTimeSeries' => $requestLogAnalytics->timeSeries($analyticsFilters, match ($this->period) {
                '15m' => 60,
                '1h' => 300,
                '7d' => 21600,
                default => 3600,
            }),
            'targetDistribution' => $requestLogAnalytics->targets($analyticsFilters),
            'targetMetrics' => GatewayTargetMetric::query()
                ->where('bucket_at', '>=', $since)
                ->orderByDesc('bucket_at')
                ->limit(50)
                ->get(),
            'clientConsumption' => $requestLogAnalytics->clients($analyticsFilters),
            'clientMetrics' => GatewayClientMetric::query()
                ->when(ctype_digit($this->clientFilter), fn ($query) => $query->where('api_client_id', (int) $this->clientFilter))
                ->where('bucket_at', '>=', $since)
                ->orderByDesc('bucket_at')
                ->limit(50)
                ->get(),
            'upstreamOptions' => Upstream::query()->orderBy('name')->get(['id', 'name']),
            'clientOptions' => ApiClient::query()->orderBy('name')->get(['id', 'name']),
            'routeOptions' => GatewayRoute::query()->orderBy('name')->get(['id', 'name']),
            'serviceHealth' => [
                'gateway' => $gatewayHealth,
                'admin' => ['status' => 'ONLINE', 'latency_ms' => null, 'error' => null],
                'postgres' => $postgresMetrics,
                'redis' => $redisMetrics,
                'reverb' => $reverbMetrics,
            ],
            'recentAudits' => AuditLog::query()
                ->with('user:id,name,email')
                ->latest('created_at')
                ->limit(8)
                ->get(),
            'recentIncidents' => Incident::query()
                ->with('upstream:id,name')
                ->latest('opened_at')
                ->limit(6)
                ->get(),
        ]);
    }
}
