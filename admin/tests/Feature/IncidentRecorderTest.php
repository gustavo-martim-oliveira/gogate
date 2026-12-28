<?php

namespace Tests\Feature;

use App\Models\Incident;
use App\Models\Upstream;
use App\Models\UpstreamTarget;
use App\Services\IncidentRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IncidentRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_failover_events_reuse_one_open_incident_and_recovery_resolves_it(): void
    {
        $upstream = Upstream::query()->create([
            'name' => 'Primary',
            'algorithm' => 'round_robin',
            'is_active' => true,
        ]);
        $target = UpstreamTarget::query()->create([
            'upstream_id' => $upstream->id,
            'url' => 'http://primary:8080',
            'weight' => 1,
            'is_healthy' => false,
        ]);

        $recorder = app(IncidentRecorder::class);
        $recorder->record([
            'type' => 'upstream_unavailable',
            'severity' => 'critical',
            'upstream_id' => (string) $upstream->id,
            'upstream_name' => $upstream->name,
            'target_id' => (string) $target->id,
            'target_url' => $target->url,
            'route_name' => 'users',
            'request_id' => 'req-one',
            'error' => 'connection refused',
        ]);
        $recorder->record([
            'type' => 'failover_executed',
            'severity' => 'warning',
            'upstream_id' => (string) $upstream->id,
            'upstream_name' => $upstream->name,
            'target_id' => (string) $target->id,
            'target_url' => $target->url,
            'alternate_url' => 'http://secondary:8080',
            'attempts' => 2,
            'result' => 'success',
            'request_id' => 'req-two',
        ]);

        $this->assertSame(1, Incident::query()->count());
        $incident = Incident::query()->firstOrFail();
        $this->assertSame(2, $incident->events()->count());

        $recorder->record([
            'type' => 'upstream_recovered',
            'severity' => 'info',
            'upstream_id' => (string) $upstream->id,
            'upstream_name' => $upstream->name,
            'target_id' => (string) $target->id,
            'target_url' => $target->url,
            'request_id' => 'req-recovery',
        ]);

        $incident->refresh();
        $this->assertSame('RESOLVED', $incident->status);
        $this->assertNotNull($incident->resolved_at);
    }

    public function test_health_events_are_idempotent_and_recovery_progress_updates_target_without_opening_an_incident(): void
    {
        $upstream = Upstream::query()->create([
            'name' => 'Orders',
            'algorithm' => 'round_robin',
            'is_active' => true,
        ]);
        $target = UpstreamTarget::query()->create([
            'upstream_id' => $upstream->id,
            'url' => 'http://orders-primary:8080',
            'weight' => 1,
            'is_healthy' => true,
        ]);
        $recorder = app(IncidentRecorder::class);
        $failure = [
            'event_id' => 'failure-event-1',
            'type' => 'upstream_unavailable',
            'severity' => 'critical',
            'upstream_id' => (string) $upstream->id,
            'target_id' => (string) $target->id,
            'target_url' => $target->url,
            'state' => 'UNHEALTHY',
            'consecutive_failures' => 3,
            'last_check_at' => now()->toIso8601String(),
            'last_latency_ms' => 25,
            'error' => 'connection refused',
        ];

        $recorder->record($failure);
        $recorder->record($failure);

        $this->assertSame(1, Incident::query()->count());
        $this->assertSame(1, Incident::query()->firstOrFail()->events()->count());
        $this->assertSame('UNHEALTHY', $target->fresh()->health_state);
        $this->assertSame(3, $target->fresh()->consecutive_failures);
        $this->assertSame(25, $target->fresh()->last_latency_ms);

        $recorder->record([
            'event_id' => 'recovering-event-1',
            'type' => 'upstream_recovering',
            'severity' => 'info',
            'upstream_id' => (string) $upstream->id,
            'target_id' => (string) $target->id,
            'target_url' => $target->url,
            'state' => 'RECOVERING',
            'consecutive_failures' => 0,
            'last_check_at' => now()->toIso8601String(),
            'last_latency_ms' => 12,
        ]);

        $target->refresh();
        $this->assertFalse($target->is_healthy);
        $this->assertSame('RECOVERING', $target->health_state);
        $this->assertSame(1, Incident::query()->count());
        $this->assertSame(2, Incident::query()->firstOrFail()->events()->count());

        $recorder->record([
            'event_id' => 'recovery-event-1',
            'type' => 'upstream_recovered',
            'severity' => 'info',
            'upstream_id' => (string) $upstream->id,
            'target_id' => (string) $target->id,
            'target_url' => $target->url,
            'state' => 'HEALTHY',
            'consecutive_failures' => 0,
            'last_check_at' => now()->toIso8601String(),
            'last_latency_ms' => 10,
        ]);

        $target->refresh();
        $this->assertTrue($target->is_healthy);
        $this->assertSame('HEALTHY', $target->health_state);
        $this->assertSame('RESOLVED', Incident::query()->firstOrFail()->status);
        $this->assertSame(3, Incident::query()->firstOrFail()->events()->count());
    }
}
