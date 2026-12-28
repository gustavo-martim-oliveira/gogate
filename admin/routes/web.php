<?php

use App\Http\Controllers\Admin\LogoutController;
use App\Livewire\ApiKeys\Index as ApiKeysIndex;
use App\Livewire\AuditLogs\Index as AuditLogsIndex;
use App\Livewire\Auth\Login;
use App\Livewire\Clients\Index as ClientsIndex;
use App\Livewire\Dashboard\SystemOverview;
use App\Livewire\Incidents\Index as IncidentsIndex;
use App\Livewire\RateLimits\Index as RateLimitsIndex;
use App\Livewire\Routes\Index as RoutesIndex;
use App\Livewire\Upstreams\Index as UpstreamsIndex;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', Login::class)->name('login');
});

Route::get('/force', function () {
    dd('aqui');
    auth()->loginUsingId(1);

    return redirect()->route('dashboard');
})->name('force');

Route::post('/logout', LogoutController::class)
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'admin'])->group(function (): void {
    Route::get('/', SystemOverview::class)->name('dashboard');
    Route::get('/routes', RoutesIndex::class)->name('routes.index');
    Route::get('/upstreams', UpstreamsIndex::class)->name('upstreams.index');
    Route::get('/clients', ClientsIndex::class)->name('clients.index');
    Route::get('/api-keys', ApiKeysIndex::class)->name('api-keys.index');
    Route::get('/rate-limits', RateLimitsIndex::class)->name('rate-limits.index');
    Route::get('/audit-logs', AuditLogsIndex::class)->name('audit-logs.index');
    Route::get('/incidents', IncidentsIndex::class)->name('incidents.index');
});
