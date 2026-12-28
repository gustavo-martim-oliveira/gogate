<?php

namespace Tests\Feature;

use App\Services\IncidentRecorder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\TestCase;

class DrainOperationalEventsTest extends TestCase
{
    public function test_event_is_acknowledged_only_after_successful_recording(): void
    {
        $payload = ['event_id' => 'event-1', 'type' => 'upstream_recovering'];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $lock = Mockery::mock();
        $lock->shouldReceive('get')->once()->andReturnTrue();
        $lock->shouldReceive('release')->once();
        Cache::shouldReceive('lock')->once()->with('gogate:drain-operational-events', 120)->andReturn($lock);

        $redis = Mockery::mock();
        $redis->shouldReceive('lRange')->once()->with('gogate:operational-events:processing', 0, 499)->andReturn([]);
        $redis->shouldReceive('rPopLPush')
            ->twice()
            ->with('gogate:operational-events', 'gogate:operational-events:processing')
            ->andReturn($raw, null);
        $redis->shouldReceive('lRem')
            ->once()
            ->with('gogate:operational-events:processing', 1, $raw)
            ->andReturn(1);
        Redis::shouldReceive('connection')->andReturn($redis);

        $this->mock(IncidentRecorder::class)
            ->shouldReceive('record')
            ->once()
            ->with($payload);

        $this->artisan('gogate:drain-operational-events')->assertExitCode(0);
    }

    public function test_recording_failure_leaves_reserved_event_for_retry(): void
    {
        $raw = json_encode(['event_id' => 'event-2', 'type' => 'upstream_recovering'], JSON_THROW_ON_ERROR);
        $lock = Mockery::mock();
        $lock->shouldReceive('get')->once()->andReturnTrue();
        $lock->shouldReceive('release')->once();
        Cache::shouldReceive('lock')->once()->with('gogate:drain-operational-events', 120)->andReturn($lock);

        $redis = Mockery::mock();
        $redis->shouldReceive('lRange')->once()->andReturn([]);
        $redis->shouldReceive('rPopLPush')
            ->once()
            ->with('gogate:operational-events', 'gogate:operational-events:processing')
            ->andReturn($raw);
        Redis::shouldReceive('connection')->andReturn($redis);

        $this->mock(IncidentRecorder::class)
            ->shouldReceive('record')
            ->once()
            ->andThrow(new \RuntimeException('database unavailable'));

        $this->artisan('gogate:drain-operational-events')->assertExitCode(1);
    }
}
