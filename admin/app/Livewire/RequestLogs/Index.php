<?php

namespace App\Livewire\RequestLogs;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\ApiClient;
use App\Models\GatewayRequestLog;
use App\Models\GatewayRoute;
use App\Models\Upstream;
use App\Services\GatewayRequestLogAnalytics;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::app')]
#[Title('GoGate')]
class Index extends Component
{
    use AuthorizesAdminActions, WithPagination;

    public string $requestId = '';

    public string $method = '';

    public string $status = '';

    public string $routeFilter = '';

    public string $upstreamFilter = '';

    public string $targetFilter = '';

    public string $apiClientFilter = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public bool $onlyErrors = false;

    public bool $onlyFailover = false;

    public string $period = '24h';

    public ?int $selectedLogId = null;

    public function mount(): void
    {
        $this->authorizePermission();
    }

    public function updatingRequestId(): void
    {
        $this->resetPage();
    }

    public function updatingMethod(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingRouteFilter(): void
    {
        $this->resetPage();
    }

    public function updatingUpstreamFilter(): void
    {
        $this->resetPage();
    }

    public function updatingTargetFilter(): void
    {
        $this->resetPage();
    }

    public function updatingApiClientFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function updatedOnlyErrors(): void
    {
        $this->resetPage();
    }

    public function updatedOnlyFailover(): void
    {
        $this->resetPage();
    }

    public function updatedPeriod(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->authorizePermission();
        $this->requestId = '';
        $this->method = '';
        $this->status = '';
        $this->routeFilter = '';
        $this->upstreamFilter = '';
        $this->targetFilter = '';
        $this->apiClientFilter = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->onlyErrors = false;
        $this->onlyFailover = false;
        $this->period = '24h';
        $this->resetPage();
    }

    public function showDetails(int $logId): void
    {
        $this->authorizePermission();
        $this->selectedLogId = $logId;
    }

    public function closeDetails(): void
    {
        $this->selectedLogId = null;
    }

    #[On('gogate-operation')]
    public function refreshRequestLogs(): void
    {
        $this->authorizePermission();
        $this->resetPage();
    }

    public function render(GatewayRequestLogAnalytics $analytics): View
    {
        $this->authorizePermission();
        $filters = $this->filters();
        $query = $analytics->query($filters);
        $logs = (clone $query)
            ->with(['failoverEvents' => fn ($query) => $query->where('event_type', 'failover_executed')->orderByDesc('occurred_at')->limit(5)])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        $selectedLog = null;
        if ($this->selectedLogId !== null) {
            $selectedLog = GatewayRequestLog::query()
                ->with([
                    'route:id,name,path',
                    'upstream:id,name',
                    'client:id,name',
                    'failoverEvents' => fn ($query) => $query->orderByDesc('occurred_at'),
                ])
                ->find($this->selectedLogId);
        }

        $bucketSeconds = match ($this->period) {
            '15m' => 60,
            '1h' => 300,
            '7d' => 21600,
            default => 3600,
        };

        return view('livewire.request-logs.index', [
            'logs' => $logs,
            'selectedLog' => $selectedLog,
            'metrics' => $analytics->metrics($filters),
            'timeSeries' => $analytics->timeSeries($filters, $bucketSeconds),
            'httpCodes' => $analytics->httpCodes($filters),
            'methods' => $analytics->methods($filters),
            'upstreams' => $analytics->upstreams($filters),
            'routes' => GatewayRoute::query()->orderBy('name')->get(['id', 'name', 'path']),
            'upstreamOptions' => Upstream::query()->orderBy('name')->get(['id', 'name']),
            'apiClients' => ApiClient::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function maskedValue(?string $value): string
    {
        if (! $value) {
            return '';
        }
        $masked = preg_replace(
            '/(?i)(authorization|api[_-]?key|token|cookie|password)\s*[=:]\s*[^\s;,]+/',
            '$1=[REDACTED]',
            $value,
        );

        return $masked ?: '[REDACTED]';
    }

    private function filters(): array
    {
        $dateFrom = trim($this->dateFrom);
        $dateTo = trim($this->dateTo);

        if ($dateFrom === '' && $dateTo === '') {
            $minutes = match ($this->period) {
                '15m' => 15,
                '1h' => 60,
                '7d' => 7 * 24 * 60,
                default => 24 * 60,
            };
            $dateFrom = now()->subMinutes($minutes)->toIso8601String();
            $dateTo = now()->toIso8601String();
        }

        return [
            'requestId' => trim($this->requestId),
            'method' => trim($this->method),
            'status' => trim($this->status),
            'route' => trim($this->routeFilter),
            'upstream' => trim($this->upstreamFilter),
            'target' => trim($this->targetFilter),
            'apiClient' => trim($this->apiClientFilter),
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'onlyErrors' => $this->onlyErrors,
            'onlyFailover' => $this->onlyFailover,
        ];
    }

    public function blockReasonLabel(?string $reason): ?string
    {
        if ($reason === null || trim($reason) === '') {
            return null;
        }

        return match ($reason) {
            'authorization_denied' => __('gateway_logs.block_reason_authorization_denied'),
            'rate_limit_exceeded' => __('gateway_logs.block_reason_rate_limit_exceeded'),
            'target_rate_limit_exceeded' => __('gateway_logs.block_reason_target_rate_limit_exceeded'),
            default => __('gateway_logs.block_reason_blocked'),
        };
    }

    private function authorizePermission(): void
    {
        abort_unless(auth()->user()?->can('gateway_requests.view'), 403);
    }
}
