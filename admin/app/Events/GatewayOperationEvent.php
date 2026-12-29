<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class GatewayOperationEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $action,
        public string $resourceType,
        public int|string|null $resourceId,
        public array $metadata,
    ) {}

    public function broadcastOn(): array
    {
        Cache::increment('gogate:reverb:published_events');
        Cache::forever('gogate:reverb:last_event_at', now()->toIso8601String());

        return [new Channel('gogate.operations')];
    }

    public function broadcastAs(): string
    {
        return 'gogate.operation';
    }
}
