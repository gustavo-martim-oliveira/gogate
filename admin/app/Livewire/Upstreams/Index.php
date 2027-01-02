<?php

namespace App\Livewire\Upstreams;

use App\Enums\FailbackStrategy;
use App\Enums\LoadBalancerAlgorithm;
use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\Incident;
use App\Models\IncidentEvent;
use App\Models\IntegrationSetting;
use App\Models\Upstream;
use App\Models\UpstreamTarget;
use App\Services\UpstreamUrlValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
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

    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public string $algorithm = 'round_robin';

    public string $failbackStrategy = 'gradual';

    public bool $isActive = true;

    public bool $requireApiKey = false;

    public ?int $targetUpstreamId = null;

    public string $targetUrl = '';

    public int $targetWeight = 1;

    public int $targetPriority = 100;

    public bool $targetHealthy = true;

    public bool $targetActive = true;

    public ?int $editingTargetId = null;

    public string $editingTargetUrl = '';

    public int $editingTargetWeight = 1;

    public int $editingTargetPriority = 100;

    public bool $editingTargetActive = true;

    public bool $editingTargetRateLimitEnabled = false;

    public ?int $editingTargetRateLimitMaxRequests = null;

    public ?int $editingTargetRateLimitWindowSeconds = null;

    public ?array $targetConnectionResult = null;

    public ?int $confirmingDeleteId = null;

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    // Trusted proxies for IP affinity (ip_hash / consistent_hash)
    public bool $trustedProxiesEnabled = false;

    public string $trustedProxiesCidrs = '';

    public function mount(): void
    {
        $this->authorizePermission('upstreams.view');
        $trusted = IntegrationSetting::query()->where('key', 'trusted_proxies')->first();
        if ($trusted) {
            $this->trustedProxiesEnabled = $trusted->enabled;
            $this->trustedProxiesCidrs = implode("\n", (array) ($trusted->config['cidrs'] ?? []));
        }
    }

    #[On('gogate-incident-alert')]
    public function refreshTargetHealth(): void
    {
        $this->authorizePermission('upstreams.view');
    }

    public function saveUpstream(): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('upstreams', 'name')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:500'],
            'algorithm' => ['required', Rule::enum(LoadBalancerAlgorithm::class)],
            'failbackStrategy' => ['required', Rule::enum(FailbackStrategy::class)],
            'isActive' => ['boolean'],
            'requireApiKey' => ['boolean'],
        ]);

        if ($this->editingId !== null) {
            $upstream = Upstream::query()->findOrFail($this->editingId);
            $upstream->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?: null,
                'algorithm' => $validated['algorithm'],
                'failback_strategy' => $validated['failbackStrategy'],
                'is_active' => $validated['isActive'],
                'require_api_key' => $validated['requireApiKey'],
            ]);
            $this->audit('upstream.updated', 'upstream', $upstream->id, ['name' => $upstream->name]);
            $this->feedbackMessage = __('notifications.upstream_updated', ['name' => $upstream->name]);
        } else {
            $upstream = Upstream::query()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?: null,
                'algorithm' => $validated['algorithm'],
                'failback_strategy' => $validated['failbackStrategy'],
                'is_active' => $validated['isActive'],
                'require_api_key' => $validated['requireApiKey'],
            ]);
            $this->audit('upstream.created', 'upstream', $upstream->id, ['name' => $upstream->name]);
            $this->feedbackMessage = __('notifications.upstream_created', ['name' => $upstream->name]);
            $this->targetUpstreamId = $upstream->id;
        }

        $this->resetUpstreamForm();
    }

    public function editUpstream(int $id): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $upstream = Upstream::query()->findOrFail($id);
        $this->editingId = $upstream->id;
        $this->name = $upstream->name;
        $this->description = (string) ($upstream->description ?? '');
        $this->algorithm = $upstream->algorithm->value;
        $this->failbackStrategy = $upstream->failback_strategy?->value ?? FailbackStrategy::Gradual->value;
        $this->isActive = $upstream->is_active;
        $this->requireApiKey = $upstream->require_api_key;
    }

    public function cancelEdit(): void
    {
        $this->resetUpstreamForm();
    }

    public function toggleUpstreamActive(int $id): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $upstream = Upstream::query()->findOrFail($id);
        $upstream->update(['is_active' => ! $upstream->is_active]);
        $this->audit('upstream.toggled', 'upstream', $upstream->id, ['is_active' => $upstream->is_active]);
    }

    public function confirmDelete(int $id): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->confirmingDeleteId = $id;
    }

    public function deleteUpstream(int $id): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $upstream = Upstream::query()->withCount('routes')->findOrFail($id);
        if ($upstream->routes_count > 0) {
            $this->errorMessage = __('notifications.upstream_delete_blocked', ['name' => $upstream->name, 'count' => $upstream->routes_count]);
            $this->confirmingDeleteId = null;

            return;
        }

        $name = $upstream->name;
        $upstream->delete();
        $this->audit('upstream.deleted', 'upstream', $id, ['name' => $name]);
        $this->confirmingDeleteId = null;
        $this->feedbackMessage = __('notifications.upstream_deleted', ['name' => $name]);
    }

    public function selectForTargets(int $upstreamId): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->targetUpstreamId = $upstreamId;
    }

    public function addTarget(UpstreamUrlValidator $validator): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $validated = $this->validate([
            'targetUpstreamId' => ['required', 'integer', 'exists:upstreams,id'],
            'targetUrl' => ['required', 'string', 'max:500'],
            'targetWeight' => ['required', 'integer', 'min:1', 'max:1000'],
            'targetPriority' => ['required', 'integer', 'min:1', 'max:65535'],
            'targetHealthy' => ['boolean'],
            'targetActive' => ['boolean'],
        ]);

        if ($urlError = $validator->validate($validated['targetUrl'], true)) {
            $this->addError('targetUrl', $urlError);

            return;
        }

        $target = UpstreamTarget::query()->create([
            'upstream_id' => $validated['targetUpstreamId'],
            'url' => rtrim(trim($validated['targetUrl']), '/'),
            'weight' => $validated['targetWeight'],
            'priority' => $validated['targetPriority'],
            'is_healthy' => $validated['targetHealthy'],
            'health_state' => $validated['targetHealthy'] ? 'HEALTHY' : 'UNHEALTHY',
            'is_active' => $validated['targetActive'],
        ]);

        $this->audit('upstream_target.created', 'upstream_target', $target->id, [
            'upstream_id' => $target->upstream_id,
            'url' => $target->url,
        ]);

        $this->targetUrl = '';
        $this->targetWeight = 1;
        $this->targetPriority = 100;
        $this->targetHealthy = true;
        $this->targetActive = true;
        $this->feedbackMessage = __('notifications.target_added');
    }

    public function toggleTargetActive(int $targetId): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $target = UpstreamTarget::query()->findOrFail($targetId);
        $target->update(['is_active' => ! $target->is_active]);
        $this->audit('upstream_target.active_toggled', 'upstream_target', $target->id, [
            'is_active' => $target->is_active,
        ]);
        $this->feedbackMessage = $target->is_active
            ? __('notifications.target_enabled')
            : __('notifications.target_disabled');
    }

    public function editTarget(int $targetId): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $target = UpstreamTarget::query()->findOrFail($targetId);
        $this->editingTargetId = $target->id;
        $this->editingTargetUrl = $target->url;
        $this->editingTargetWeight = $target->weight;
        $this->editingTargetPriority = $target->priority;
        $this->editingTargetActive = $target->is_active;
        $this->editingTargetRateLimitEnabled = $target->rate_limit_enabled;
        $this->editingTargetRateLimitMaxRequests = $target->rate_limit_max_requests;
        $this->editingTargetRateLimitWindowSeconds = $target->rate_limit_window_seconds;
        $this->targetConnectionResult = null;
    }

    public function cancelTargetEdit(): void
    {
        $this->editingTargetId = null;
        $this->targetConnectionResult = null;
        $this->resetMessages();
    }

    public function updateTarget(UpstreamUrlValidator $validator): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $validated = $this->validate([
            'editingTargetUrl' => ['required', 'string', 'max:500'],
            'editingTargetWeight' => ['required', 'integer', 'min:1', 'max:1000'],
            'editingTargetPriority' => ['required', 'integer', 'min:1', 'max:65535'],
            'editingTargetActive' => ['boolean'],
            'editingTargetRateLimitEnabled' => ['boolean'],
            'editingTargetRateLimitMaxRequests' => ['nullable', 'required_if:editingTargetRateLimitEnabled,true', 'integer', 'min:1', 'max:1000000'],
            'editingTargetRateLimitWindowSeconds' => ['nullable', 'required_if:editingTargetRateLimitEnabled,true', 'integer', 'min:1', 'max:86400'],
        ]);

        if ($urlError = $validator->validate($validated['editingTargetUrl'], true)) {
            $this->addError('editingTargetUrl', $urlError);

            return;
        }

        $target = UpstreamTarget::query()->findOrFail($this->editingTargetId);
        $target->update([
            'url' => rtrim(trim($validated['editingTargetUrl']), '/'),
            'weight' => $validated['editingTargetWeight'],
            'priority' => $validated['editingTargetPriority'],
            'is_active' => $validated['editingTargetActive'],
            'rate_limit_enabled' => $validated['editingTargetRateLimitEnabled'],
            'rate_limit_max_requests' => $validated['editingTargetRateLimitEnabled'] ? $validated['editingTargetRateLimitMaxRequests'] : null,
            'rate_limit_window_seconds' => $validated['editingTargetRateLimitEnabled'] ? $validated['editingTargetRateLimitWindowSeconds'] : null,
        ]);

        $this->audit('upstream_target.updated', 'upstream_target', $target->id, [
            'url' => $target->url,
            'weight' => $target->weight,
            'priority' => $target->priority,
            'is_active' => $target->is_active,
            'rate_limit_enabled' => $target->rate_limit_enabled,
        ]);
        $this->feedbackMessage = __('notifications.target_updated');
        $this->editingTargetId = null;
        $this->targetConnectionResult = null;
    }

    public function checkTargetConnection(int $targetId, UpstreamUrlValidator $validator): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $target = UpstreamTarget::query()->findOrFail($targetId);
        if ($urlError = $validator->validate($target->url, true)) {
            $this->targetConnectionResult = [
                'status' => 'error',
                'latency_ms' => 0,
                'error' => $urlError,
            ];
            $this->errorMessage = __('notifications.target_connection_failed');

            return;
        }

        $started = hrtime(true);
        try {
            $response = Http::timeout(3)->get($target->url);
            $latency = (int) round((hrtime(true) - $started) / 1_000_000);
            $successful = $response->successful();
            $this->targetConnectionResult = [
                'status' => $successful ? 'connected' : 'error',
                'latency_ms' => $latency,
                'error' => $successful ? null : 'HTTP '.$response->status(),
            ];
            $this->feedbackMessage = $successful
                ? __('notifications.target_connection_success', ['latency' => $latency])
                : __('notifications.target_connection_http_error');
        } catch (\Throwable $exception) {
            $latency = (int) round((hrtime(true) - $started) / 1_000_000);
            $this->targetConnectionResult = [
                'status' => 'error',
                'latency_ms' => $latency,
                'error' => $exception->getMessage(),
            ];
            $this->errorMessage = __('notifications.target_connection_failed');
        }

        $this->audit('upstream_target.connection_checked', 'upstream_target', $target->id, [
            'url' => $target->url,
            'result' => $this->targetConnectionResult,
        ]);
    }

    public function reintegrateTarget(int $targetId): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $target = UpstreamTarget::query()->findOrFail($targetId);
        $now = now();
        $target->update([
            'is_healthy' => true,
            'health_state' => 'HEALTHY',
            'consecutive_failures' => 0,
            'last_error' => null,
            'last_recovery_at' => $now,
            'manual_reintegrated_at' => $now,
        ]);

        $openIncident = Incident::query()
            ->where('upstream_target_id', $target->id)
            ->whereIn('status', ['OPEN', 'INVESTIGATING'])
            ->latest('opened_at')
            ->first();

        if ($openIncident) {
            $openIncident->update([
                'status' => 'RESOLVED',
                'resolved_at' => $now,
                'duration_ms' => max(0, $now->diffInMilliseconds($openIncident->opened_at)),
            ]);
            IncidentEvent::query()->create([
                'incident_id' => $openIncident->id,
                'event_type' => 'failback_executed',
                'severity' => 'info',
                'result' => 'manual_reintegration',
                'occurred_at' => $now,
            ]);
        }

        $this->audit('upstream_target.reintegrated', 'upstream_target', $target->id, ['url' => $target->url]);
        $this->feedbackMessage = __('upstreams.target_reintegrated');
    }

    public function saveTrustedProxies(): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $lines = preg_split('/\r\n|\r|\n/', $this->trustedProxiesCidrs) ?: [];
        $cidrs = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            if (! $this->isValidCidrOrIp($trimmed)) {
                $this->addError('trustedProxiesCidrs', __('upstreams.invalid_trusted_proxy_cidr', ['value' => $trimmed]));

                return;
            }
            $cidrs[] = $trimmed;
        }
        $cidrs = array_values(array_unique($cidrs));

        $setting = IntegrationSetting::query()->updateOrCreate(
            ['key' => 'trusted_proxies'],
            [
                'enabled' => $this->trustedProxiesEnabled,
                'config' => ['cidrs' => $cidrs],
            ]
        );

        $this->audit('trusted_proxies.updated', 'integration_setting', $setting->id, [
            'enabled' => $this->trustedProxiesEnabled,
            'cidrs' => $cidrs,
        ]);
        $this->feedbackMessage = __('upstreams.trusted_proxies_saved');
    }

    public function deleteTarget(int $targetId): void
    {
        $this->authorizePermission('upstreams.manage');
        $this->resetMessages();

        $target = UpstreamTarget::query()->findOrFail($targetId);
        $url = $target->url;
        $target->delete();

        $this->audit('upstream_target.deleted', 'upstream_target', $targetId, ['url' => $url]);
        $this->feedbackMessage = __('notifications.target_removed');
    }

    public function render(): View
    {
        $this->authorizePermission('upstreams.view');

        return view('livewire.upstreams.index', [
            'upstreams' => Upstream::query()
                ->with(['targets', 'routes:id,upstream_id'])
                ->orderBy('name')
                ->paginate(10),
            'allUpstreams' => Upstream::query()->orderBy('name')->get(['id', 'name']),
            'algorithms' => LoadBalancerAlgorithm::cases(),
            'failbackStrategies' => FailbackStrategy::cases(),
        ]);
    }

    private function isValidCidrOrIp(string $value): bool
    {
        if (! str_contains($value, '/')) {
            return filter_var($value, FILTER_VALIDATE_IP) !== false;
        }
        [$ip, $prefix] = explode('/', $value, 2);
        if (! ctype_digit($prefix)) {
            return false;
        }
        $mask = (int) $prefix;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return $mask >= 0 && $mask <= 32;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            return $mask >= 0 && $mask <= 128;
        }

        return false;
    }

    private function resetUpstreamForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->description = '';
        $this->algorithm = LoadBalancerAlgorithm::RoundRobin->value;
        $this->failbackStrategy = FailbackStrategy::Gradual->value;
        $this->isActive = true;
        $this->requireApiKey = false;
    }

    private function resetMessages(): void
    {
        $this->feedbackMessage = null;
        $this->errorMessage = null;
    }
}
