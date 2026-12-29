<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Throwable;

class RedisMonitor
{
    public function snapshot(): array
    {
        try {
            $connection = Redis::connection();
            $pong = (string) $connection->ping();
            $info = $connection->info();
            $server = $info['Server'] ?? [];
            $clients = $info['Clients'] ?? [];
            $memory = $info['Memory'] ?? [];
            $stats = $info['Stats'] ?? [];
            $keyspace = $info['Keyspace'] ?? [];

            $usedMemory = (int) ($memory['used_memory'] ?? 0);
            $maxMemory = (int) ($memory['maxmemory'] ?? 0);
            $hits = (int) ($stats['keyspace_hits'] ?? 0);
            $misses = (int) ($stats['keyspace_misses'] ?? 0);
            $operations = (int) ($stats['total_commands_processed'] ?? 0);

            $streams = [];
            foreach (['gogate:gateway-request-logs', 'gogate:operational-events', 'gogate:operational-events:processing'] as $key) {
                $streams[$key] = (int) $connection->command('LLEN', [$key]);
            }

            return [
                'status' => 'ONLINE',
                'ping' => $pong,
                'host' => config('database.redis.default.host'),
                'port' => (int) config('database.redis.default.port'),
                'version' => (string) ($server['redis_version'] ?? 'unknown'),
                'uptime_seconds' => (int) ($server['uptime_in_seconds'] ?? 0),
                'used_memory' => $usedMemory,
                'max_memory' => $maxMemory,
                'memory_percent' => $maxMemory > 0 ? round($usedMemory / $maxMemory * 100, 2) : null,
                'connected_clients' => (int) ($clients['connected_clients'] ?? 0),
                'commands_processed' => $operations,
                'operations_per_second' => (int) ($stats['instantaneous_ops_per_sec'] ?? 0),
                'hit_rate' => ($hits + $misses) > 0 ? round($hits / ($hits + $misses) * 100, 2) : null,
                'miss_rate' => ($hits + $misses) > 0 ? round($misses / ($hits + $misses) * 100, 2) : null,
                'keyspace' => $keyspace,
                'streams' => $streams,
                'checked_at' => now(),
                'error' => null,
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'OFFLINE',
                'host' => config('database.redis.default.host'),
                'port' => (int) config('database.redis.default.port'),
                'checked_at' => now(),
                'error' => $exception->getMessage(),
            ];
        }
    }
}
