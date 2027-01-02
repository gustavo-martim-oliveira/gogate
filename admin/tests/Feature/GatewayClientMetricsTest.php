<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\GatewayClientMetric;
use App\Models\GatewayRequestLog;
use App\Models\GatewayTargetMetric;
use App\Services\GatewayClientMetricsAggregator;
use App\Services\GatewayRequestLogAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\TestCase;

class GatewayClientMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_aggregation_groups_by_internal_client_id_only_and_tracks_status_and_blocks(): void
    {
        $clientA = ApiClient::query()->create(['name' => 'Client A', 'is_active' => true]);
        $clientB = ApiClient::query()->create(['name' => 'Client B', 'is_active' => true]);
        $bucket = now()->startOfHour()->addMinutes(5);

        foreach ([
            ['client-a-1', $clientA->id, 200, 100, null],
            ['client-a-2', $clientA->id, 503, 300, 'rate_limit_exceeded'],
            ['client-a-3', $clientA->id, 403, 200, 'authorization_denied'],
            ['client-b-1', $clientB->id, 201, 50, null],
            ['anonymous-1', null, 200, 10, null],
        ] as [$requestId, $clientId, $status, $latency, $reason]) {
            GatewayRequestLog::query()->create([
                'request_id' => $requestId,
                'api_client_id' => $clientId,
                'method' => 'GET',
                'path' => '/api/orders',
                'response_status' => $status,
                'response_time_ms' => $latency,
                'block_reason' => $reason,
                'created_at' => $bucket,
            ]);
        }

        $aggregator = app(GatewayClientMetricsAggregator::class);
        $this->assertSame(2, $aggregator->aggregate(now()->subHour(), now()->addHour()));
        // Re-running over the same window must upsert, never duplicate counts.
        $this->assertSame(2, $aggregator->aggregate(now()->subHour(), now()->addHour()));

        $this->assertSame(2, GatewayClientMetric::query()->count());
        $metricA = GatewayClientMetric::query()->where('api_client_id', $clientA->id)->firstOrFail();
        $this->assertSame(3, $metricA->requests_total);
        $this->assertSame(1, $metricA->successes);
        $this->assertSame(2, $metricA->errors);
        $this->assertSame(2, $metricA->blocked_total);
        $this->assertSame(200, $metricA->average_latency_ms);
        $this->assertSame(300, $metricA->p95_latency_ms);

        $metricB = GatewayClientMetric::query()->where('api_client_id', $clientB->id)->firstOrFail();
        $this->assertSame(1, $metricB->requests_total);
        $this->assertSame(1, $metricB->successes);
        $this->assertSame(0, $metricB->errors);
        $this->assertSame(0, $metricB->blocked_total);

        $clients = app(GatewayRequestLogAnalytics::class)->clients();
        $this->assertCount(2, $clients);
        $this->assertSame($clientA->id, $clients[0]['api_client_id']);
        $this->assertSame('Client A', $clients[0]['client_name']);
        $this->assertSame(3, $clients[0]['total']);
        $this->assertSame(2, $clients[0]['blocked_total']);
        $this->assertSame($clientB->id, $clients[1]['api_client_id']);
    }

    public function test_drain_persists_normalized_block_reason_and_aggregates_client_metrics_without_duplication(): void
    {
        $client = ApiClient::query()->create(['name' => 'Partner', 'is_active' => true]);
        $payloads = [
            [
                'request_id' => 'drain-ok',
                'api_client_id' => $client->id,
                'method' => 'GET',
                'path' => '/api/orders/1',
                'response_status' => 200,
                'response_time_ms' => 40,
            ],
            [
                'request_id' => 'drain-denied',
                'api_client_id' => $client->id,
                'method' => 'POST',
                'path' => '/api/orders/1',
                'response_status' => 403,
                'response_time_ms' => 5,
                'block_reason' => 'authorization_denied',
            ],
            [
                'request_id' => 'drain-unknown-reason',
                'api_client_id' => $client->id,
                'method' => 'GET',
                'path' => '/api/orders/1',
                'response_status' => 429,
                'response_time_ms' => 1,
                'block_reason' => 'bad reason with spaces',
            ],
        ];
        $raws = array_map(static fn (array $payload): string => json_encode($payload, JSON_THROW_ON_ERROR), $payloads);

        $redis = Mockery::mock();
        foreach ([...$raws, null, $raws[0]] as $value) {
            $redis->shouldReceive('rPop')->once()->andReturn($value);
        }
        $redis->shouldReceive('rPop')->andReturnNull();
        Redis::shouldReceive('connection')->andReturn($redis);

        $this->artisan('gogate:drain-request-logs')->assertExitCode(0);

        $this->assertSame(3, GatewayRequestLog::query()->count());
        $this->assertNull(GatewayRequestLog::query()->where('request_id', 'drain-ok')->firstOrFail()->block_reason);
        $this->assertSame('authorization_denied', GatewayRequestLog::query()->where('request_id', 'drain-denied')->firstOrFail()->block_reason);
        $this->assertSame('blocked', GatewayRequestLog::query()->where('request_id', 'drain-unknown-reason')->firstOrFail()->block_reason);
        $this->assertSame(0, GatewayTargetMetric::query()->count());

        $metric = GatewayClientMetric::query()->where('api_client_id', $client->id)->firstOrFail();
        $this->assertSame(3, $metric->requests_total);
        $this->assertSame(1, $metric->successes);
        $this->assertSame(2, $metric->errors);
        $this->assertSame(2, $metric->blocked_total);

        // Re-draining an identical request ID must not double-count logs or client metrics.
        $this->artisan('gogate:drain-request-logs')->assertExitCode(0);
        $this->assertSame(3, GatewayRequestLog::query()->count());
        $this->assertSame(3, GatewayClientMetric::query()->where('api_client_id', $client->id)->firstOrFail()->requests_total);
    }

    public function test_client_metrics_are_never_keyed_by_api_key_or_ip(): void
    {
        $client = ApiClient::query()->create(['name' => 'Partner', 'is_active' => true]);
        GatewayRequestLog::query()->create([
            'request_id' => 'no-sensitive-dimensions',
            'api_client_id' => $client->id,
            'method' => 'GET',
            'path' => '/api/orders',
            'response_status' => 200,
            'response_time_ms' => 25,
            'ip_address' => '198.51.100.7',
            'created_at' => now(),
        ]);

        app(GatewayClientMetricsAggregator::class)->aggregate(now()->subHour(), now()->addHour());
        $columns = GatewayClientMetric::query()->firstOrFail()->getAttributes();

        $this->assertArrayNotHasKey('api_key', $columns);
        $this->assertArrayNotHasKey('api_key_id', $columns);
        $this->assertArrayNotHasKey('key_hash', $columns);
        $this->assertArrayNotHasKey('ip_address', $columns);
        $this->assertSame($client->id, $columns['api_client_id']);
    }
}
