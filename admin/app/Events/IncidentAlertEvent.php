<?php

namespace App\Events;

use App\Models\Incident;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class IncidentAlertEvent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Incident $incident, public string $eventType) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('gogate.incidents')];
    }

    public function broadcastAs(): string
    {
        return 'incident.alert';
    }

    public function broadcastWith(): array
    {
        Cache::increment('gogate:reverb:published_events');
        Cache::forever('gogate:reverb:last_event_at', now()->toIso8601String());

        return [
            'id' => $this->incident->id,
            'type' => $this->eventType,
            'severity' => $this->incident->severity,
            'status' => $this->incident->status,
            'title' => $this->incident->title,
            'upstream' => $this->incident->upstream?->name,
            'route' => $this->incident->route_path,
            'url' => route('incidents.index', ['selectedIncidentId' => $this->incident->id]),
        ];
    }
}
