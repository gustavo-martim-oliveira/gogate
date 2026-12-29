<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class ReverbMonitor
{
    public function snapshot(): array
    {
        $host = (string) config('broadcasting.connections.reverb.options.host', config('reverb.servers.reverb.host', 'reverb'));
        $port = (int) config('broadcasting.connections.reverb.options.port', config('reverb.servers.reverb.port', 8081));
        $started = hrtime(true);

        if ($host === '' || $port < 1) {
            return [
                'state' => 'CONFIGURED',
                'status' => 'UNKNOWN',
                'host' => $host,
                'port' => $port,
                'checked_at' => now(),
                'error' => 'Reverb host or port is not configured.',
            ];
        }

        $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $error, 2);
        $latency = round((hrtime(true) - $started) / 1_000_000, 2);
        if (! is_resource($socket)) {
            return [
                'state' => 'UNAVAILABLE',
                'status' => 'OFFLINE',
                'host' => $host,
                'port' => $port,
                'latency_ms' => $latency,
                'checked_at' => now(),
                'error' => $errno.': '.$error,
            ];
        }

        fclose($socket);

        return [
            'state' => 'CONNECTED',
            'status' => 'ONLINE',
            'host' => $host,
            'port' => $port,
            'latency_ms' => $latency,
            'published_events' => (int) Cache::get('gogate:reverb:published_events', 0),
            'publication_failures' => (int) Cache::get('gogate:reverb:publication_failures', 0),
            'last_event_at' => Cache::get('gogate:reverb:last_event_at'),
            'checked_at' => now(),
            'error' => null,
        ];
    }
}
