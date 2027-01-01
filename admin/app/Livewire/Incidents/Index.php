<?php

namespace App\Livewire\Incidents;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\Incident;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::app')]
#[Title('GoGate')]
class Index extends Component
{
    use AuthorizesAdminActions, WithPagination;

    public string $upstreamFilter = '';

    public string $serviceFilter = '';

    public string $routeFilter = '';

    public string $severityFilter = '';

    public string $statusFilter = '';

    public string $typeFilter = '';

    public string $periodFilter = '';

    #[Url]
    public ?int $selectedIncidentId = null;

    public function mount(): void
    {
        $this->authorizePermission('incidents.view');
    }

    public function updatingUpstreamFilter(): void
    {
        $this->resetPage();
    }

    public function updatingServiceFilter(): void
    {
        $this->resetPage();
    }

    public function updatingRouteFilter(): void
    {
        $this->resetPage();
    }

    public function updatingSeverityFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatingPeriodFilter(): void
    {
        $this->resetPage();
    }

    public function showDetails(int $incidentId): void
    {
        $this->authorizePermission('incidents.view');
        $this->selectedIncidentId = $incidentId;
    }

    public function closeDetails(): void
    {
        $this->selectedIncidentId = null;
    }

    public function investigate(int $incidentId): void
    {
        $this->authorizePermission('incidents.manage');
        Incident::query()->whereKey($incidentId)->update(['status' => 'INVESTIGATING']);
    }

    public function resolve(int $incidentId): void
    {
        $this->authorizePermission('incidents.manage');
        $incident = Incident::query()->findOrFail($incidentId);
        $incident->update([
            'status' => 'RESOLVED',
            'resolved_at' => now(),
            'duration_ms' => max(0, now()->diffInMilliseconds($incident->opened_at)),
        ]);
    }

    #[On('gogate-incident-alert')]
    public function refreshIncidents(): void
    {
        $this->authorizePermission('incidents.view');
        $this->resetPage();
    }

    public function render(): View
    {
        $this->authorizePermission('incidents.view');

        $incidents = Incident::query()
            ->with(['upstream:id,name', 'target:id,url', 'route:id,name,path'])
            ->when($this->upstreamFilter !== '', fn ($q) => $q->whereHas('upstream', fn ($q) => $q->where('name', 'like', '%'.$this->upstreamFilter.'%')))
            ->when($this->serviceFilter !== '', fn ($q) => $q->where('service_name', 'like', '%'.$this->serviceFilter.'%'))
            ->when($this->routeFilter !== '', fn ($q) => $q->where('route_path', 'like', '%'.$this->routeFilter.'%'))
            ->when($this->severityFilter !== '', fn ($q) => $q->where('severity', $this->severityFilter))
            ->when($this->statusFilter !== '', fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->typeFilter !== '', fn ($q) => $q->where('occurrence_type', $this->typeFilter))
            ->when($this->periodFilter === '24h', fn ($q) => $q->where('opened_at', '>=', now()->subDay()))
            ->when($this->periodFilter === '7d', fn ($q) => $q->where('opened_at', '>=', now()->subDays(7)))
            ->when($this->periodFilter === '30d', fn ($q) => $q->where('opened_at', '>=', now()->subDays(30)))
            ->orderByRaw("CASE WHEN status = 'OPEN' THEN 0 WHEN status = 'INVESTIGATING' THEN 1 ELSE 2 END")
            ->latest('opened_at')
            ->paginate(20);

        $selectedIncident = $this->selectedIncidentId
            ? Incident::query()->with(['upstream:id,name', 'target:id,url', 'route:id,name,path', 'events'])->find($this->selectedIncidentId)
            : null;

        return view('livewire.incidents.index', [
            'incidents' => $incidents,
            'selectedIncident' => $selectedIncident,
            'types' => Incident::query()->select('occurrence_type')->distinct()->pluck('occurrence_type'),
        ]);
    }
}
