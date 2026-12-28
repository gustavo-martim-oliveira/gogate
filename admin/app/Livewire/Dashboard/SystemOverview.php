<?php

namespace App\Livewire\Dashboard;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\ApiClient;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\GatewayRequestLog;
use App\Models\GatewayRoute;
use App\Models\Incident;
use App\Models\IncidentEvent;
use App\Models\RateLimitPolicy;
use App\Models\Upstream;
use App\Models\UpstreamTarget;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('GoGate — Control Plane Overview')]
class SystemOverview extends Component
{
    use AuthorizesAdminActions;

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    #[On('gogate-operation')]
    public function refreshForOperation(): void
    {
        $this->authorizeAdmin();
    }

    #[On('gogate-incident-alert')]
    public function refreshForIncident(): void
    {
        $this->authorizeAdmin();
    }

    public function render(): View
    {
        return view('livewire.dashboard.system-overview', [
            'stats' => [
                'routes' => GatewayRoute::query()->where('is_active', true)->count(),
                'routes_total' => GatewayRoute::query()->count(),
                'upstreams' => Upstream::query()->where('is_active', true)->count(),
                'healthy_targets' => UpstreamTarget::query()->where('is_healthy', true)->count(),
                'unhealthy_targets' => UpstreamTarget::query()->where('is_healthy', false)->count(),
                'clients' => ApiClient::query()->where('is_active', true)->count(),
                'api_keys' => ApiKey::query()->where('is_active', true)->count(),
                'rate_limits' => RateLimitPolicy::query()->where('is_active', true)->count(),
                'requests' => GatewayRequestLog::query()->count(),
                'request_errors' => GatewayRequestLog::query()->where('response_status', '>=', 400)->count(),
                'average_latency_ms' => (int) round((float) GatewayRequestLog::query()->avg('response_time_ms')),
                'incidents_open' => Incident::query()->whereIn('status', ['OPEN', 'INVESTIGATING'])->count(),
                'failovers' => Incident::query()->where('occurrence_type', 'failover_executed')->count(),
                'failover_successes' => IncidentEvent::query()->where('event_type', 'failover_executed')->where('result', 'success')->count(),
            ],
            'recentAudits' => AuditLog::query()
                ->with('user:id,name,email')
                ->latest('created_at')
                ->limit(8)
                ->get(),
            'recentIncidents' => Incident::query()
                ->with('upstream:id,name')
                ->latest('opened_at')
                ->limit(6)
                ->get(),
        ]);
    }
}
