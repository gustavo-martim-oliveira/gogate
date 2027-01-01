<?php

use App\Http\Controllers\Admin\BackupDownloadController;
use App\Http\Controllers\Admin\ExportDownloadController;
use App\Http\Controllers\Admin\LogoutController;
use App\Http\Controllers\LocaleController;
use App\Livewire\ApiKeys\Index as ApiKeysIndex;
use App\Livewire\AuditLogs\Index as AuditLogsIndex;
use App\Livewire\Auth\Login;
use App\Livewire\Backups\Index as BackupsIndex;
use App\Livewire\Clients\Index as ClientsIndex;
use App\Livewire\Dashboard\SystemOverview;
use App\Livewire\Exports\Index as ExportsIndex;
use App\Livewire\Incidents\Index as IncidentsIndex;
use App\Livewire\Infrastructure\Database as DatabaseInfrastructure;
use App\Livewire\Infrastructure\Redis as RedisInfrastructure;
use App\Livewire\Infrastructure\Reverb as ReverbInfrastructure;
use App\Livewire\Install\Installer;
use App\Livewire\Integrations\Index as IntegrationsIndex;
use App\Livewire\RateLimits\Index as RateLimitsIndex;
use App\Livewire\RequestLogs\Index as RequestLogsIndex;
use App\Livewire\Roles\Index as RolesIndex;
use App\Livewire\Routes\Index as RoutesIndex;
use App\Livewire\Slack\Index as SlackIndex;
use App\Livewire\Upstreams\Index as UpstreamsIndex;
use App\Livewire\Users\Index as UsersIndex;
use App\Services\InstallationManager;
use Illuminate\Support\Facades\Route;

Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');

Route::get('/', function (InstallationManager $installation) {
    if (! $installation->isInstalled()) {
        return redirect()->route('install');
    }

    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::get('/install', Installer::class)
    ->middleware('not-installed')
    ->name('install');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', Login::class)->name('login');
});

Route::post('/logout', LogoutController::class)
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'admin'])->group(function (): void {
    Route::get('/dashboard', SystemOverview::class)->middleware('can:dashboard.view')->name('dashboard');
    Route::get('/routes', RoutesIndex::class)->middleware('can:routes.view')->name('routes.index');
    Route::get('/upstreams', UpstreamsIndex::class)->middleware('can:upstreams.view')->name('upstreams.index');
    Route::get('/clients', ClientsIndex::class)->middleware('can:api_clients.manage')->name('clients.index');
    Route::get('/api-keys', ApiKeysIndex::class)->middleware('can:api_keys.manage')->name('api-keys.index');
    Route::get('/rate-limits', RateLimitsIndex::class)->middleware('can:rate_limits.manage')->name('rate-limits.index');
    Route::get('/audit-logs', AuditLogsIndex::class)->middleware('can:audit_logs.view')->name('audit-logs.index');
    Route::get('/incidents', IncidentsIndex::class)->middleware('can:incidents.view')->name('incidents.index');
    Route::get('/users', UsersIndex::class)->middleware('can:users.view')->name('users.index');
    Route::get('/infra/redis', RedisInfrastructure::class)->middleware('can:redis.view')->name('infra.redis');
    Route::get('/infra/database', DatabaseInfrastructure::class)->middleware('can:database.view')->name('infra.database');
    Route::get('/infra/reverb', ReverbInfrastructure::class)->middleware('can:reverb.view')->name('infra.reverb');
    Route::get('/roles', RolesIndex::class)->middleware('can:roles.view')->name('roles.index');
    Route::get('/gateway-request-logs', RequestLogsIndex::class)->middleware('can:gateway_requests.view')->name('gateway-request-logs.index');
    Route::get('/integrations', IntegrationsIndex::class)->middleware('can:integrations.manage')->name('integrations.index');
    Route::get('/slack', SlackIndex::class)->middleware('can:slack.manage')->name('slack.index');
    Route::get('/backups', BackupsIndex::class)->name('backups.index');
    Route::get('/backups/{backup}/download', BackupDownloadController::class)->middleware('can:backups.download')->name('backups.download');
    Route::get('/exports', ExportsIndex::class)->name('exports.index');
    Route::get('/exports/{export}/download', ExportDownloadController::class)->name('exports.download');
});
