<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyGatewayInternalToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredToken = (string) config('services.gateway.internal_token', '');
        if ($configuredToken === '') {
            return response()->json([
                'error' => 'Gateway internal authentication is not configured.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $providedToken = (string) ($request->bearerToken() ?: $request->header('X-Gateway-Token', ''));

        if ($providedToken === '' || ! hash_equals($configuredToken, $providedToken)) {
            return response()->json([
                'error' => 'Unauthorized gateway service credentials.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
