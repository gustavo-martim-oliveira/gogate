<?php

namespace App\Livewire\Routes;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\GatewayRoute;
use App\Models\RateLimitPolicy;
use App\Models\Upstream;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::app')]
#[Title('GoGate')]
class Index extends Component
{
    use AuthorizesAdminActions, WithPagination;

    public const AVAILABLE_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'];

    public ?int $editingId = null;

    public string $name = '';

    public string $path = '/api/';

    /** @var array<int, string> */
    public array $methods = ['GET'];

    public ?int $upstreamId = null;

    public ?int $rateLimitPolicyId = null;

    public bool $stripPrefix = false;

    public bool $isActive = true;

    public bool $requireApiKey = false;

    public string $search = '';

    public ?int $confirmingDeleteId = null;

    public ?string $feedbackMessage = null;

    public function mount(): void
    {
        $this->authorizePermission('routes.view');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function save(): void
    {
        $this->authorizePermission('routes.manage');
        $this->feedbackMessage = null;

        $this->path = '/'.ltrim(trim($this->path), '/');
        if ($this->rateLimitPolicyId === 0) {
            $this->rateLimitPolicyId = null;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('gateway_routes', 'name')->ignore($this->editingId)],
            'path' => ['required', 'string', 'max:255', 'regex:/^\/([^\s*]*(\/\*)?)?$/'],
            'methods' => ['required', 'array', 'min:1'],
            'methods.*' => ['string', Rule::in(self::AVAILABLE_METHODS)],
            'upstreamId' => ['required', 'integer', 'exists:upstreams,id'],
            'rateLimitPolicyId' => ['nullable', 'integer', 'exists:rate_limit_policies,id'],
            'stripPrefix' => ['boolean'],
            'isActive' => ['boolean'],
            'requireApiKey' => ['boolean'],
        ], [
            'path.regex' => 'Path must start with / and any wildcard must end with /*.',
        ]);

        $payload = [
            'name' => $validated['name'],
            'path' => $validated['path'],
            'methods' => array_values(array_unique($validated['methods'])),
            'upstream_id' => $validated['upstreamId'],
            'rate_limit_policy_id' => $validated['rateLimitPolicyId'],
            'strip_prefix' => $validated['stripPrefix'],
            'is_active' => $validated['isActive'],
            'require_api_key' => $validated['requireApiKey'],
        ];

        if ($this->editingId !== null) {
            $route = GatewayRoute::query()->findOrFail($this->editingId);
            $route->update($payload);
            $this->audit('route.updated', 'gateway_route', $route->id, ['name' => $route->name, 'path' => $route->path]);
            $this->feedbackMessage = __('notifications.route_updated', ['name' => $route->name]);
        } else {
            $route = GatewayRoute::query()->create($payload);
            $this->audit('route.created', 'gateway_route', $route->id, ['name' => $route->name, 'path' => $route->path]);
            $this->feedbackMessage = __('notifications.route_created', ['name' => $route->name]);
        }

        $this->resetForm();
    }

    public function edit(int $id): void
    {
        $this->authorizePermission('routes.manage');
        $this->feedbackMessage = null;

        $route = GatewayRoute::query()->findOrFail($id);
        $this->editingId = $route->id;
        $this->name = $route->name;
        $this->path = $route->path;
        $this->methods = $route->methods ?? ['GET'];
        $this->upstreamId = $route->upstream_id;
        $this->rateLimitPolicyId = $route->rate_limit_policy_id;
        $this->stripPrefix = $route->strip_prefix;
        $this->isActive = $route->is_active;
        $this->requireApiKey = $route->require_api_key;
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $this->authorizePermission('routes.manage');
        $route = GatewayRoute::query()->findOrFail($id);
        $route->update(['is_active' => ! $route->is_active]);
        $this->audit('route.toggled', 'gateway_route', $route->id, ['is_active' => $route->is_active]);
    }

    public function confirmDelete(int $id): void
    {
        $this->authorizePermission('routes.manage');
        $this->confirmingDeleteId = $id;
    }

    public function delete(int $id): void
    {
        $this->authorizePermission('routes.manage');
        $route = GatewayRoute::query()->findOrFail($id);
        $name = $route->name;
        $route->delete();

        $this->audit('route.deleted', 'gateway_route', $id, ['name' => $name]);
        $this->confirmingDeleteId = null;
        $this->feedbackMessage = __('notifications.route_deleted', ['name' => $name]);
    }

    public function render(): View
    {
        $this->authorizePermission('routes.view');

        $routes = GatewayRoute::query()
            ->with(['upstream:id,name,require_api_key', 'rateLimitPolicy:id,name,max_requests,window_seconds'])
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('path', 'like', $term));
            })
            ->orderBy('path')
            ->paginate(10);

        $upstreams = Upstream::query()->orderBy('name')->get(['id', 'name', 'is_active', 'require_api_key']);
        $selectedUpstream = $upstreams->firstWhere('id', $this->upstreamId);

        return view('livewire.routes.index', [
            'routes' => $routes,
            'upstreams' => $upstreams,
            'selectedUpstreamRequiresApiKey' => (bool) $selectedUpstream?->require_api_key,
            'policies' => RateLimitPolicy::query()->orderBy('name')->get(['id', 'name', 'max_requests', 'window_seconds']),
            'availableMethods' => self::AVAILABLE_METHODS,
        ]);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->path = '/api/';
        $this->methods = ['GET'];
        $this->upstreamId = null;
        $this->rateLimitPolicyId = null;
        $this->stripPrefix = false;
        $this->isActive = true;
        $this->requireApiKey = false;
    }
}
