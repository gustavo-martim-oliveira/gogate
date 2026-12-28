<?php

namespace App\Livewire\AuditLogs;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::app')]
#[Title('Audit Logs — GoGate')]
class Index extends Component
{
    use AuthorizesAdminActions, WithPagination;

    public string $resourceFilter = '';

    public string $actionSearch = '';

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function updatingResourceFilter(): void
    {
        $this->resetPage();
    }

    public function updatingActionSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $logs = AuditLog::query()
            ->with('user:id,name,email')
            ->when($this->resourceFilter !== '', fn ($q) => $q->where('resource_type', $this->resourceFilter))
            ->when($this->actionSearch !== '', fn ($q) => $q->where('action', 'like', '%'.$this->actionSearch.'%'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        $resourceTypes = AuditLog::query()
            ->select('resource_type')
            ->distinct()
            ->orderBy('resource_type')
            ->pluck('resource_type');

        return view('livewire.audit-logs.index', [
            'logs' => $logs,
            'resourceTypes' => $resourceTypes,
        ]);
    }
}
