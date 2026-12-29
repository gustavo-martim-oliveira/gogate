<?php

namespace App\Http\Middleware;

use App\Services\InstallationManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app(InstallationManager::class)->isInstalled()) {
            return redirect()->route('login');
        }

        return $next($request);
    }
}
