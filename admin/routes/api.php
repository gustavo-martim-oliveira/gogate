<?php

use App\Http\Controllers\Internal\GatewayConfigController;
use App\Http\Middleware\VerifyGatewayInternalToken;
use Illuminate\Support\Facades\Route;

Route::prefix('internal/gateway')
    ->middleware(VerifyGatewayInternalToken::class)
    ->group(function (): void {
        Route::get('/config', [GatewayConfigController::class, 'config'])->name('internal.gateway.config');
        Route::get('/health', [GatewayConfigController::class, 'health'])->name('internal.gateway.health');
    });
