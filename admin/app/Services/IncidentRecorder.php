<?php

namespace App\Services;

use App\Events\IncidentAlertEvent;
use App\Jobs\SendSlackNotificationJob;
use App\Models\GatewayRoute;
use App\Models\Incident;
use App\Models\IncidentEvent;
use App\Models\Upstream;
use App\Models\UpstreamTarget;
use Illuminate\Support\Facades\DB;

class IncidentRecorder
{
    public function record(array $payload): ?Incident
    {
        $type = (string) ($payload['type'] ?? 'unknown');
        $eventID = substr((string) ($payload['event_id'] ?? ''), 0, 64) ?: null;
        if ($eventID !== null) {
            $processed = IncidentEvent::query()->where('event_id', $eventID)->with('incident')->first();
            if ($processed) {
                return $processed->incident;
            }
        }

        return DB::transaction(function () use ($payload, $type, $eventID): ?Incident {
            $upstream = $this->findUpstream($payload);
            $target = $this->findTarget($payload, $upstream);
            $route = $this->findRoute($payload);

            $targetURL = (string) ($payload['target_url'] ?? '');
            $routeName = (string) ($payload['route_name'] ?? '');
            $requestID = substr((string) ($payload['request_id'] ?? ''), 0, 64) ?: null;

            if ($type === 'upstream_recovering') {
                $this->updateTargetHealth($target, $payload, false);
                $incident = $this->openIncident($upstream?->id, $target?->id, $route?->id, $targetURL);
                if ($incident) {
                    $this->addEvent($incident, $payload, $requestID, $routeName, $eventID);
                    event(new IncidentAlertEvent($incident->fresh(), 'upstream_recovering'));
                }

                return $incident;
            }

            if ($type === 'upstream_recovered') {
                $this->updateTargetHealth($target, $payload, true);
                $incident = $this->openIncident($upstream?->id, $target?->id, $route?->id, $targetURL);
                if ($incident) {
                    $incident->update([
                        'status' => 'RESOLVED',
                        'resolved_at' => now(),
                        'duration_ms' => max(0, now()->diffInMilliseconds($incident->opened_at)),
                    ]);
                    $this->addEvent($incident, $payload, $requestID, $routeName, $eventID);
                    event(new IncidentAlertEvent($incident->fresh(), 'upstream_recovered'));
                }

                return $incident;
            }

            if ($type === 'upstream_unavailable') {
                $this->updateTargetHealth($target, $payload, false);
            }

            $severity = match ($type) {
                'no_healthy_destination' => 'critical',
                'failover_executed' => 'warning',
                'circuit_breaker_open' => 'critical',
                default => (string) ($payload['severity'] ?? 'warning'),
            };

            $incident = $this->openIncident($upstream?->id, $target?->id, $route?->id, $targetURL);
            $created = false;
            if (! $incident) {
                $title = match ($type) {
                    'failover_executed' => 'Failover executado',
                    'no_healthy_destination' => 'Nenhum destino saudável disponível',
                    'circuit_breaker_open' => 'Circuit Breaker aberto',
                    default => 'Upstream indisponível',
                };
                $incident = Incident::query()->create([
                    'upstream_id' => $upstream?->id,
                    'upstream_target_id' => $target?->id,
                    'gateway_route_id' => $route?->id,
                    'title' => $title,
                    'service_name' => $upstream?->name,
                    'route_path' => $route?->path,
                    'occurrence_type' => $type,
                    'severity' => $severity,
                    'status' => 'OPEN',
                    'opened_at' => now(),
                    'metadata' => $this->safeMetadata($payload),
                ]);
                $created = true;
            } else {
                $incident->update([
                    'severity' => $severity,
                    'metadata' => array_merge($incident->metadata ?? [], $this->safeMetadata($payload)),
                ]);
            }

            $this->addEvent($incident, $payload, $requestID, $routeName, $eventID);

            if ($created && in_array($type, ['upstream_unavailable', 'failover_executed', 'no_healthy_destination', 'circuit_breaker_open'], true)) {
                $fresh = $incident->fresh();
                event(new IncidentAlertEvent($fresh, $type));
                SendSlackNotificationJob::dispatch(array_merge($this->safeMetadata($payload), [
                    'event_id' => $eventID,
                    'type' => $type,
                    'severity' => $severity,
                    'incident_id' => $fresh?->id,
                    'service_name' => $upstream?->name ?? 'gogate-gateway',
                    'route_path' => $route?->path,
                    'occurred_at' => now()->toIso8601String(),
                ]));
            }

            return $incident;
        });
    }

    private function findUpstream(array $payload): ?Upstream
    {
        $id = is_numeric($payload['upstream_id'] ?? null) ? (int) $payload['upstream_id'] : null;
        if ($id) {
            $upstream = Upstream::query()->find($id);
            if ($upstream) {
                return $upstream;
            }
        }

        $name = trim((string) ($payload['upstream_name'] ?? ''));

        return $name !== '' ? Upstream::query()->where('name', $name)->first() : null;
    }

    private function findTarget(array $payload, ?Upstream $upstream): ?UpstreamTarget
    {
        $id = is_numeric($payload['target_id'] ?? null) ? (int) $payload['target_id'] : null;
        if ($id) {
            $target = UpstreamTarget::query()->find($id);
            if ($target) {
                return $target;
            }
        }

        $url = trim((string) ($payload['target_url'] ?? ''));
        if ($url !== '') {
            $query = UpstreamTarget::query()->where('url', $url);
            if ($upstream) {
                $query->where('upstream_id', $upstream->id);
            }

            return $query->first();
        }

        return null;
    }

    private function findRoute(array $payload): ?GatewayRoute
    {
        $name = trim((string) ($payload['route_name'] ?? ''));

        return $name !== '' ? GatewayRoute::query()->where('name', $name)->first() : null;
    }

    private function openIncident(?int $upstreamId, ?int $targetId, ?int $routeId, string $targetURL): ?Incident
    {
        $query = Incident::query()->whereIn('status', ['OPEN', 'INVESTIGATING']);
        if ($targetId) {
            $query->where('upstream_target_id', $targetId);
        } elseif ($upstreamId && $routeId) {
            $query->where('upstream_id', $upstreamId)->where('gateway_route_id', $routeId);
        } elseif ($upstreamId) {
            $query->where('upstream_id', $upstreamId)->whereNull('upstream_target_id');
        } elseif ($routeId) {
            $query->where('gateway_route_id', $routeId)->whereNull('upstream_target_id');
        } else {
            return null;
        }

        return $query->latest('opened_at')->first();
    }

    private function addEvent(Incident $incident, array $payload, ?string $requestID, string $routeName, ?string $eventID): void
    {
        IncidentEvent::query()->create([
            'incident_id' => $incident->id,
            'event_id' => $eventID,
            'event_type' => (string) ($payload['type'] ?? 'unknown'),
            'severity' => (string) ($payload['severity'] ?? 'warning'),
            'request_id' => $requestID,
            'alternate_target_url' => isset($payload['alternate_url'])
                ? substr((string) $payload['alternate_url'], 0, 500)
                : null,
            'attempts' => (int) ($payload['attempts'] ?? 0),
            'result' => isset($payload['result']) ? substr((string) $payload['result'], 0, 40) : null,
            'error' => isset($payload['error']) ? substr((string) $payload['error'], 0, 5000) : null,
            'metadata' => $this->safeMetadata($payload),
            'occurred_at' => now(),
        ]);
    }

    private function updateTargetHealth(?UpstreamTarget $target, array $payload, bool $healthy): void
    {
        if (! $target) {
            return;
        }

        $state = strtoupper((string) ($payload['state'] ?? ($healthy ? 'HEALTHY' : 'UNHEALTHY')));
        $attributes = [
            'is_healthy' => $healthy,
            'health_state' => $state,
            'last_checked_at' => $payload['last_check_at'] ?? now(),
            'consecutive_failures' => max(0, (int) ($payload['consecutive_failures'] ?? 0)),
            'last_latency_ms' => isset($payload['last_latency_ms']) ? max(0, (int) $payload['last_latency_ms']) : $target->last_latency_ms,
        ];

        if ($healthy) {
            $attributes['last_error'] = null;
            $attributes['last_recovery_at'] = now();
        } elseif ($state === 'UNHEALTHY') {
            $attributes['last_error'] = substr((string) ($payload['error'] ?? 'upstream unavailable'), 0, 5000);
            $attributes['last_failed_at'] = now();
        }

        $target->update($attributes);
    }

    private function safeMetadata(array $payload): array
    {
        unset($payload['authorization'], $payload['api_key'], $payload['token'], $payload['password'], $payload['secret']);

        return $payload;
    }
}
