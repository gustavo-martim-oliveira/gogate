<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

class PostgresMonitor
{
    public function snapshot(): array
    {
        $started = hrtime(true);
        try {
            $latency = $this->latencyMilliseconds($started);
            $version = (string) (DB::selectOne('select version() as version')->version ?? 'unknown');
            $database = (string) DB::selectOne('select current_database() as name')->name;

            $connections = (int) (DB::selectOne('select count(*) as total from pg_stat_activity')->total ?? 0);
            $states = DB::select('
                select state, count(*)::int as total
                from pg_stat_activity
                where datname = current_database()
                group by state
            ');
            $active = 0;
            $idle = 0;
            foreach ($states as $state) {
                if ($state->state === 'active') {
                    $active = (int) $state->total;
                } elseif ($state->state === 'idle') {
                    $idle = (int) $state->total;
                }
            }

            $size = (int) (DB::selectOne('select pg_database_size(current_database()) as size')->size ?? 0);
            $tables = DB::select('
                select relname as name,
                       pg_total_relation_size(relid) as bytes
                from pg_catalog.pg_statio_user_tables
                order by pg_total_relation_size(relid) desc
                limit 10
            ');

            $counts = [];
            foreach (['gateway_routes', 'upstreams', 'api_clients', 'api_keys', 'gateway_request_logs', 'incidents'] as $table) {
                $exists = (bool) DB::selectOne('select to_regclass(?) as name', ['public.'.$table])?->name;
                if ($exists) {
                    $counts[$table] = (int) (DB::selectOne('select count(*) as total from '.$table)->total ?? 0);
                }
            }

            return [
                'status' => 'ONLINE',
                'driver' => config('database.default'),
                'version' => $version,
                'database' => $database,
                'connections' => $connections,
                'active_connections' => $active,
                'idle_connections' => $idle,
                'database_size' => $size,
                'tables' => $tables,
                'counts' => $counts,
                'latency_ms' => $latency,
                'checked_at' => now(),
                'error' => null,
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'OFFLINE',
                'driver' => config('database.default'),
                'database' => config('database.connections.'.config('database.default').'.database'),
                'checked_at' => now(),
                'latency_ms' => $this->latencyMilliseconds($started),
                'error' => $exception->getMessage(),
            ];
        }
    }

    private function latencyMilliseconds(int $started): float
    {
        return round((hrtime(true) - $started) / 1_000_000, 2);
    }
}
