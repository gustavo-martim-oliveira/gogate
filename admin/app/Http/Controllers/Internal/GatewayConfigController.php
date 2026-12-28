<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Services\GatewayConfigBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class GatewayConfigController extends Controller
{
    public function config(GatewayConfigBuilder $builder): JsonResponse
    {
        return response()->json($builder->build());
    }

    public function health(): JsonResponse
    {
        $databaseOk = true;
        $redisOk = true;

        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            $databaseOk = false;
        }

        try {
            Redis::connection()->ping();
        } catch (Throwable) {
            $redisOk = false;
        }

        $healthy = $databaseOk;
        $status = $healthy ? 200 : 503;

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'service' => 'gogate-control-plane',
            'checks' => [
                'database' => $databaseOk ? 'ok' : 'error',
                'redis' => $redisOk ? 'ok' : 'unavailable',
            ],
            'timestamp' => now()->toIso8601String(),
        ], $status);
    }
}
