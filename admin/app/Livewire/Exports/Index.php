<?php

namespace App\Livewire\Exports;

use App\Jobs\GenerateDataExportJob;
use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\DataExport;
use App\Models\Upstream;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::app')]
#[Title('GoGate')]
class Index extends Component
{
    use AuthorizesAdminActions, WithPagination;

    public string $exportType = 'request_logs';

    public string $format = 'csv';

    // Request Logs filters
    public string $reqDateFrom = '';

    public string $reqDateTo = '';

    public string $reqMethod = '';

    public string $reqStatus = '';

    public string $reqRoute = '';

    public string $reqUpstream = '';

    public string $reqTarget = '';

    public string $reqApiClient = '';

    public bool $reqOnlyErrors = false;

    // Audit Logs filters
    public string $auditDateFrom = '';

    public string $auditDateTo = '';

    public string $auditUser = '';

    public string $auditAction = '';

    public string $auditResourceType = '';

    // Routes filters
    public string $routeSearch = '';

    public string $routeMethod = '';

    public string $routeUpstreamId = '';

    public string $routeIsActive = '';

    public ?string $feedbackMessage = null;

    public function mount(): void
    {
        $this->authorizeAnyPermission('exports.request_logs', 'exports.audit_logs', 'exports.routes');

        if (Auth::user()?->can('exports.request_logs')) {
            $this->exportType = 'request_logs';
        } elseif (Auth::user()?->can('exports.audit_logs')) {
            $this->exportType = 'audit_logs';
        } else {
            $this->exportType = 'routes';
        }
    }

    public function createExport(): void
    {
        $this->validate([
            'exportType' => ['required', 'in:request_logs,audit_logs,routes'],
            'format' => ['required', 'in:csv,json'],
        ]);

        $permission = match ($this->exportType) {
            'request_logs' => 'exports.request_logs',
            'audit_logs' => 'exports.audit_logs',
            'routes' => 'exports.routes',
        };
        $this->authorizePermission($permission);

        $filters = match ($this->exportType) {
            'request_logs' => array_filter([
                'dateFrom' => $this->reqDateFrom,
                'dateTo' => $this->reqDateTo,
                'method' => $this->reqMethod,
                'status' => $this->reqStatus,
                'route' => $this->reqRoute,
                'upstream' => $this->reqUpstream,
                'target' => $this->reqTarget,
                'apiClient' => $this->reqApiClient,
                'onlyErrors' => $this->reqOnlyErrors,
            ], fn ($v) => $v !== '' && $v !== false),
            'audit_logs' => array_filter([
                'dateFrom' => $this->auditDateFrom,
                'dateTo' => $this->auditDateTo,
                'user' => $this->auditUser,
                'action' => $this->auditAction,
                'resourceType' => $this->auditResourceType,
            ], fn ($v) => $v !== ''),
            'routes' => array_filter([
                'search' => $this->routeSearch,
                'method' => $this->routeMethod,
                'upstreamId' => $this->routeUpstreamId,
                'isActive' => $this->routeIsActive,
            ], fn ($v) => $v !== ''),
        };

        $export = DataExport::query()->create([
            'user_id' => Auth::id(),
            'export_type' => $this->exportType,
            'format' => $this->format,
            'filters' => $filters,
            'status' => 'queued',
        ]);

        GenerateDataExportJob::dispatch($export->id);

        $this->audit('export.requested', 'data_export', $export->id, [
            'export_type' => $this->exportType,
            'format' => $this->format,
            'filters' => $filters,
        ]);

        $this->feedbackMessage = __('exports.queued');
    }

    public function render(): View
    {
        $this->authorizeAnyPermission('exports.request_logs', 'exports.audit_logs', 'exports.routes');

        $allowedTypes = [];
        if (Auth::user()?->can('exports.request_logs')) {
            $allowedTypes[] = 'request_logs';
        }
        if (Auth::user()?->can('exports.audit_logs')) {
            $allowedTypes[] = 'audit_logs';
        }
        if (Auth::user()?->can('exports.routes')) {
            $allowedTypes[] = 'routes';
        }

        return view('livewire.exports.index', [
            'exports' => DataExport::query()
                ->with('user:id,name')
                ->whereIn('export_type', $allowedTypes)
                ->latest('id')
                ->paginate(15),
            'allowedTypes' => $allowedTypes,
            'upstreams' => Upstream::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
