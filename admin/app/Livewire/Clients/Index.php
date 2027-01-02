<?php

namespace App\Livewire\Clients;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\ApiClient;
use App\Models\ApiClientPolicy;
use App\Models\GatewayRoute;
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

    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public bool $isActive = true;

    public bool $policyEnabled = false;

    public string $allowedUpstreamIds = '';

    public string $allowedRouteIds = '';

    public string $allowedMethods = '';

    public string $allowedPaths = '';

    public ?int $confirmingDeleteId = null;

    public ?string $feedbackMessage = null;

    public function mount(): void
    {
        $this->authorizePermission('api_clients.manage');
    }

    public function save(): void
    {
        $this->authorizePermission('api_clients.manage');
        $this->feedbackMessage = null;

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('api_clients', 'name')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:500'],
            'isActive' => ['boolean'],
            'policyEnabled' => ['boolean'],
            'allowedUpstreamIds' => ['nullable', 'string', 'max:500'],
            'allowedRouteIds' => ['nullable', 'string', 'max:500'],
            'allowedMethods' => ['nullable', 'string', 'max:200'],
            'allowedPaths' => ['nullable', 'string', 'max:2000'],
        ]);

        $policyData = null;
        if ($validated['policyEnabled']) {
            $upstreamIds = $this->parseIntList((string) ($validated['allowedUpstreamIds'] ?? ''));
            if ($upstreamIds === null) {
                $this->addError('allowedUpstreamIds', __('api_clients.invalid_upstream_ids'));

                return;
            }
            if ($upstreamIds !== [] && Upstream::query()->whereIn('id', $upstreamIds)->count() !== count($upstreamIds)) {
                $this->addError('allowedUpstreamIds', __('api_clients.invalid_upstream_ids'));

                return;
            }

            $routeIds = $this->parseIntList((string) ($validated['allowedRouteIds'] ?? ''));
            if ($routeIds === null) {
                $this->addError('allowedRouteIds', __('api_clients.invalid_route_ids'));

                return;
            }
            if ($routeIds !== [] && GatewayRoute::query()->whereIn('id', $routeIds)->count() !== count($routeIds)) {
                $this->addError('allowedRouteIds', __('api_clients.invalid_route_ids'));

                return;
            }

            $methods = $this->parseMethodList((string) ($validated['allowedMethods'] ?? ''));
            if ($methods === null) {
                $this->addError('allowedMethods', __('api_clients.invalid_methods'));

                return;
            }

            $paths = $this->parsePathList((string) ($validated['allowedPaths'] ?? ''));
            if ($paths === null) {
                $this->addError('allowedPaths', __('api_clients.invalid_paths'));

                return;
            }

            if ($upstreamIds === [] && $routeIds === [] && $methods === [] && $paths === []) {
                $this->addError('allowedPaths', __('api_clients.policy_requires_restriction'));

                return;
            }

            $policyData = [
                'is_active' => true,
                'allowed_upstream_ids' => $upstreamIds !== [] ? $upstreamIds : null,
                'allowed_route_ids' => $routeIds !== [] ? $routeIds : null,
                'allowed_methods' => $methods !== [] ? $methods : null,
                'allowed_paths' => $paths !== [] ? $paths : null,
            ];
        }

        if ($this->editingId !== null) {
            $client = ApiClient::query()->findOrFail($this->editingId);
            $client->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?: null,
                'is_active' => $validated['isActive'],
            ]);
            $this->syncPolicy($client, $policyData);
            $this->audit('client.updated', 'api_client', $client->id, [
                'name' => $client->name,
                'policy_enabled' => $policyData !== null,
            ]);
            $this->feedbackMessage = __('notifications.client_updated', ['name' => $client->name]);
        } else {
            $client = ApiClient::query()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?: null,
                'is_active' => $validated['isActive'],
            ]);
            $this->syncPolicy($client, $policyData);
            $this->audit('client.created', 'api_client', $client->id, [
                'name' => $client->name,
                'policy_enabled' => $policyData !== null,
            ]);
            $this->feedbackMessage = __('notifications.client_created', ['name' => $client->name]);
        }

        $this->resetForm();
    }

    public function edit(int $id): void
    {
        $this->authorizePermission('api_clients.manage');
        $client = ApiClient::query()->with('policy')->findOrFail($id);
        $this->editingId = $client->id;
        $this->name = $client->name;
        $this->description = (string) ($client->description ?? '');
        $this->isActive = $client->is_active;

        $policy = $client->policy;
        $this->policyEnabled = $policy !== null;
        $this->allowedUpstreamIds = $policy && $policy->allowed_upstream_ids
            ? implode(', ', $policy->allowed_upstream_ids)
            : '';
        $this->allowedRouteIds = $policy && $policy->allowed_route_ids
            ? implode(', ', $policy->allowed_route_ids)
            : '';
        $this->allowedMethods = $policy && $policy->allowed_methods
            ? implode(', ', $policy->allowed_methods)
            : '';
        $this->allowedPaths = $policy && $policy->allowed_paths
            ? implode("\n", $policy->allowed_paths)
            : '';
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $this->authorizePermission('api_clients.manage');
        $client = ApiClient::query()->findOrFail($id);
        $client->update(['is_active' => ! $client->is_active]);
        $this->audit('client.toggled', 'api_client', $client->id, ['is_active' => $client->is_active]);
    }

    public function togglePolicy(int $id): void
    {
        $this->authorizePermission('api_clients.manage');
        $client = ApiClient::query()->with('policy')->findOrFail($id);
        if (! $client->policy) {
            $this->feedbackMessage = __('api_clients.policy_missing');

            return;
        }
        $client->policy->update(['is_active' => ! $client->policy->is_active]);
        $this->audit('client.policy_toggled', 'api_client', $client->id, [
            'is_active' => $client->policy->is_active,
        ]);
        $this->feedbackMessage = __('notifications.client_policy_updated', ['name' => $client->name]);
    }

    public function confirmDelete(int $id): void
    {
        $this->authorizePermission('api_clients.manage');
        $this->confirmingDeleteId = $id;
    }

    public function delete(int $id): void
    {
        $this->authorizePermission('api_clients.manage');
        $client = ApiClient::query()->findOrFail($id);
        $name = $client->name;
        $client->delete();

        $this->audit('client.deleted', 'api_client', $id, ['name' => $name]);
        $this->confirmingDeleteId = null;
        $this->feedbackMessage = __('notifications.client_deleted', ['name' => $name]);
    }

    public function render(): View
    {
        $this->authorizePermission('api_clients.manage');

        return view('livewire.clients.index', [
            'clients' => ApiClient::query()
                ->with('policy')
                ->withCount('apiKeys')
                ->orderBy('name')
                ->paginate(10),
            'upstreams' => Upstream::query()->orderBy('name')->get(['id', 'name']),
            'routes' => GatewayRoute::query()->orderBy('path')->get(['id', 'name', 'path']),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $policyData
     */
    private function syncPolicy(ApiClient $client, ?array $policyData): void
    {
        if ($policyData === null) {
            $client->policy()->delete();

            return;
        }

        $client->policy()->updateOrCreate(
            ['api_client_id' => $client->id],
            $policyData
        );
    }

    /**
     * @return array<int, int>|null
     */
    private function parseIntList(string $raw): ?array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        $items = preg_split('/[\s,]+/', $trimmed, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $ids = [];
        foreach ($items as $item) {
            if (! ctype_digit($item) || (int) $item <= 0) {
                return null;
            }
            $ids[] = (int) $item;
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return array<int, string>|null
     */
    private function parseMethodList(string $raw): ?array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        $items = preg_split('/[\s,]+/', $trimmed, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $methods = [];
        foreach ($items as $item) {
            $upper = strtoupper($item);
            if (! in_array($upper, ApiClientPolicy::HTTP_METHODS, true)) {
                return null;
            }
            $methods[] = $upper;
        }

        return array_values(array_unique($methods));
    }

    /**
     * @return array<int, string>|null
     */
    private function parsePathList(string $raw): ?array
    {
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $paths = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            if (! ApiClientPolicy::isValidPathPattern($trimmed)) {
                return null;
            }
            $paths[] = $trimmed;
        }

        return array_values(array_unique($paths));
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->description = '';
        $this->isActive = true;
        $this->policyEnabled = false;
        $this->allowedUpstreamIds = '';
        $this->allowedRouteIds = '';
        $this->allowedMethods = '';
        $this->allowedPaths = '';
    }
}
