<?php

namespace Tests\Feature;

use App\Livewire\RequestLogs\Index as RequestLogsIndex;
use App\Models\ApiClient;
use App\Models\GatewayRequestLog;
use App\Models\GatewayRoute;
use App\Models\GatewayTargetMetric;
use App\Models\Incident;
use App\Models\IncidentEvent;
use App\Models\Upstream;
use App\Models\User;
use App\Services\GatewayRequestLogAnalytics;
use App\Services\GatewayTargetMetricsAggregator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GatewayRequestLogsTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_logs_page_requires_acl_permission(): void
    {
        Permission::findOrCreate('gateway_requests.view', 'web');
        $viewer = Role::findOrCreate('Viewer', 'web');
        $user = User::factory()->create(['is_admin' => false]);
        $user->assignRole($viewer);

        $this->actingAs($user)
            ->get('/gateway-request-logs')
            ->assertForbidden();
    }

    public function test_request_logs_list_filters_and_details_are_real(): void
    {
        $permission = Permission::findOrCreate('gateway_requests.view', 'web');
        $role = Role::findOrCreate('Request Viewer', 'web');
        $role->givePermissionTo($permission);
        $user = User::factory()->create(['is_admin' => false]);
        $user->assignRole($role);

        $upstream = Upstream::query()->create([
            'name' => 'Users API',
            'algorithm' => 'round_robin',
            'is_active' => true,
            'require_api_key' => false,
        ]);
        $route = GatewayRoute::query()->create([
            'name' => 'users-list',
            'path' => '/api/users',
            'methods' => ['GET'],
            'upstream_id' => $upstream->id,
            'strip_prefix' => false,
            'is_active' => true,
            'require_api_key' => false,
        ]);
        $client = ApiClient::query()->create([
            'name' => 'Mobile App',
            'is_active' => true,
        ]);

        $log = GatewayRequestLog::query()->create([
            'request_id' => 'req-search-123',
            'route_id' => $route->id,
            'upstream_id' => $upstream->id,
            'api_client_id' => $client->id,
            'method' => 'GET',
            'path' => '/api/users/42',
            'response_status' => 503,
            'response_time_ms' => 250,
            'ip_address' => '192.0.2.10',
            'created_at' => now(),
        ]);
        GatewayRequestLog::query()->create([
            'request_id' => 'req-success',
            'route_id' => $route->id,
            'upstream_id' => $upstream->id,
            'api_client_id' => null,
            'method' => 'POST',
            'path' => '/api/users',
            'response_status' => 201,
            'response_time_ms' => 50,
            'ip_address' => '192.0.2.11',
            'created_at' => now()->subMinute(),
        ]);

        $incident = Incident::query()->create([
            'upstream_id' => $upstream->id,
            'gateway_route_id' => $route->id,
            'title' => 'Failover executed',
            'occurrence_type' => 'failover_executed',
            'severity' => 'warning',
            'status' => 'RESOLVED',
            'opened_at' => now(),
        ]);
        IncidentEvent::query()->create([
            'incident_id' => $incident->id,
            'event_id' => 'event-1',
            'event_type' => 'failover_executed',
            'severity' => 'warning',
            'request_id' => $log->request_id,
            'alternate_target_url' => 'http://127.0.0.1:9002',
            'attempts' => 2,
            'result' => 'success',
            'error' => 'Authorization: Bearer secret-token',
            'occurred_at' => now(),
        ]);

        Livewire::actingAs($user);
        Livewire::test(RequestLogsIndex::class)
            ->assertSee('Gateway Request Logs')
            ->set('requestId', 'req-search')
            ->assertSee('req-search-123')
            ->assertDontSee('req-success')
            ->set('requestId', '')
            ->set('onlyErrors', true)
            ->assertSee('req-search-123')
            ->assertDontSee('req-success')
            ->set('onlyErrors', false)
            ->set('onlyFailover', true)
            ->assertSee('req-search-123')
            ->assertDontSee('req-success')
            ->call('showDetails', $log->id)
            ->assertSee('192.0.2.10')
            ->assertSee('http://127.0.0.1:9002')
            ->assertSee('[REDACTED]');
    }

    public function test_request_log_analytics_uses_database_aggregations(): void
    {
        $upstream = Upstream::query()->create([
            'name' => 'Orders',
            'algorithm' => 'round_robin',
            'is_active' => true,
            'require_api_key' => false,
        ]);
        $route = GatewayRoute::query()->create([
            'name' => 'orders',
            'path' => '/api/orders',
            'methods' => ['GET'],
            'upstream_id' => $upstream->id,
            'strip_prefix' => false,
            'is_active' => true,
            'require_api_key' => false,
        ]);

        GatewayRequestLog::query()->create([
            'request_id' => 'req-1',
            'route_id' => $route->id,
            'upstream_id' => $upstream->id,
            'method' => 'GET',
            'path' => '/api/orders/1',
            'response_status' => 200,
            'response_time_ms' => 100,
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);
        GatewayRequestLog::query()->create([
            'request_id' => 'req-2',
            'route_id' => $route->id,
            'upstream_id' => $upstream->id,
            'method' => 'POST',
            'path' => '/api/orders',
            'response_status' => 500,
            'response_time_ms' => 300,
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);

        $analytics = app(GatewayRequestLogAnalytics::class);
        $metrics = $analytics->metrics();

        $this->assertSame(2, $metrics['total']);
        $this->assertSame(1, $metrics['successes']);
        $this->assertSame(1, $metrics['errors']);
        $this->assertSame(50.0, $metrics['error_rate']);
        $this->assertSame(200, $metrics['average_latency_ms']);
        $this->assertCount(2, $analytics->methods());
        $this->assertCount(2, $analytics->httpCodes());
        $this->assertCount(1, $analytics->upstreams());
        $this->assertNotEmpty($analytics->timeSeries([], 3600));
    }

    public function test_target_metrics_aggregator_persists_real_percentiles_and_errors(): void
    {
        $upstream = Upstream::query()->create([
            'name' => 'Targets',
            'algorithm' => 'round_robin',
            'is_active' => true,
        ]);
        $route = GatewayRoute::query()->create([
            'name' => 'target-metrics',
            'path' => '/api/target-metrics',
            'methods' => ['GET'],
            'upstream_id' => $upstream->id,
            'strip_prefix' => false,
            'is_active' => true,
        ]);

        foreach ([100, 200, 500, 800] as $index => $latency) {
            GatewayRequestLog::query()->create([
                'request_id' => 'target-metric-'.$index,
                'route_id' => $route->id,
                'upstream_id' => $upstream->id,
                'target_url' => 'http://target-a.test',
                'attempts' => $index === 3 ? 2 : 1,
                'failover_executed' => $index === 3,
                'error' => $latency === 800 ? 'upstream transport timeout' : null,
                'method' => 'GET',
                'path' => '/api/target-metrics',
                'response_status' => $latency === 800 ? 504 : 200,
                'response_time_ms' => $latency,
                'created_at' => now()->startOfHour()->addMinutes($index),
            ]);
        }

        $from = now()->subHour();
        $to = now()->addHour();
        $aggregated = app(GatewayTargetMetricsAggregator::class)->aggregate($from, $to);

        $this->assertGreaterThanOrEqual(1, $aggregated);
        $metric = GatewayTargetMetric::query()->where('target_url', 'http://target-a.test')->first();
        $this->assertNotNull($metric);
        $this->assertSame(4, $metric->requests_total);
        $this->assertSame(3, $metric->successes);
        $this->assertSame(1, $metric->errors);
        $this->assertSame(100, $metric->minimum_latency_ms);
        $this->assertSame(800, $metric->maximum_latency_ms);
        $this->assertGreaterThanOrEqual(500, $metric->p95_latency_ms);
        $this->assertSame(1, $metric->timeout_count);
        $this->assertSame(1, $metric->failover_attempt_count);
    }

    public function test_request_log_time_series_groups_hour_and_day(): void
    {
        $base = now()->startOfDay()->addHours(10);

        foreach ([
            ['req-hour-1', 200],
            ['req-hour-2', 500],
            ['req-hour-3', 503],
        ] as [$requestId, $status]) {
            GatewayRequestLog::query()->create([
                'request_id' => $requestId,
                'method' => 'GET',
                'path' => '/api/test',
                'response_status' => $status,
                'response_time_ms' => 100,
                'ip_address' => '127.0.0.1',
                'created_at' => $base,
            ]);
        }

        GatewayRequestLog::query()->create([
            'request_id' => 'req-next-hour',
            'method' => 'GET',
            'path' => '/api/test',
            'response_status' => 500,
            'response_time_ms' => 150,
            'ip_address' => '127.0.0.1',
            'created_at' => $base->copy()->addHour(),
        ]);

        $analytics = app(GatewayRequestLogAnalytics::class);
        $hourly = $analytics->timeSeries([], 3600);
        $daily = $analytics->timeSeries([], 86400);

        $this->assertCount(2, $hourly);
        $this->assertSame(3, $hourly[0]['total']);
        $this->assertSame(2, $hourly[0]['errors']);
        $this->assertSame(1, $hourly[1]['total']);
        $this->assertSame(1, $hourly[1]['errors']);
        $this->assertCount(1, $daily);
        $this->assertSame(4, $daily[0]['total']);
        $this->assertSame(3, $daily[0]['errors']);

        $empty = $analytics->timeSeries([
            'dateFrom' => now()->addYear()->toIso8601String(),
            'dateTo' => now()->addYear()->addDay()->toIso8601String(),
        ], 3600);
        $this->assertSame([], $empty);
    }

    public function test_request_log_time_series_counts_failovers(): void
    {
        $log = GatewayRequestLog::query()->create([
            'request_id' => 'req-failover',
            'method' => 'GET',
            'path' => '/api/failover',
            'response_status' => 200,
            'response_time_ms' => 75,
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);

        $upstream = Upstream::query()->create([
            'name' => 'Failover Upstream',
            'algorithm' => 'round_robin',
            'is_active' => true,
            'require_api_key' => false,
        ]);
        $incident = Incident::query()->create([
            'upstream_id' => $upstream->id,
            'title' => 'Failover',
            'occurrence_type' => 'failover_executed',
            'severity' => 'warning',
            'status' => 'RESOLVED',
            'opened_at' => now(),
        ]);
        IncidentEvent::query()->create([
            'incident_id' => $incident->id,
            'event_id' => 'event-failover',
            'event_type' => 'failover_executed',
            'severity' => 'warning',
            'request_id' => $log->request_id,
            'attempts' => 2,
            'result' => 'success',
            'occurred_at' => now(),
        ]);

        $series = app(GatewayRequestLogAnalytics::class)->timeSeries([], 3600);

        $this->assertNotEmpty($series);
        $this->assertSame(1, $series[array_key_last($series)]['failovers']);
    }

    public function test_request_logs_support_server_pagination(): void
    {
        $permission = Permission::findOrCreate('gateway_requests.view', 'web');
        $role = Role::findOrCreate('Request Viewer', 'web');
        $role->givePermissionTo($permission);
        $user = User::factory()->create(['is_admin' => false]);
        $user->assignRole($role);

        for ($index = 1; $index <= 25; $index++) {
            GatewayRequestLog::query()->create([
                'request_id' => 'paginated-'.$index,
                'method' => 'GET',
                'path' => '/test/'.$index,
                'response_status' => 200,
                'response_time_ms' => 10,
                'created_at' => now()->subSeconds($index),
            ]);
        }

        Livewire::actingAs($user);
        Livewire::test(RequestLogsIndex::class)
            ->assertSee('paginated-')
            ->assertSee('2')
            ->assertSee('Next');
    }
}
