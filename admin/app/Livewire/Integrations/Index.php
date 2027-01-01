<?php

namespace App\Livewire\Integrations;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\IntegrationSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('layouts::app')]
#[Title('GoGate')]
class Index extends Component
{
    use AuthorizesAdminActions;

    public bool $prometheusEnabled = true;

    public string $prometheusEndpoint = '';

    public string $prometheusToken = '';

    public bool $hasPrometheusToken = false;

    public bool $otelEnabled = false;

    public string $otelEndpoint = '';

    public string $otelProtocol = 'http/protobuf';

    public bool $otelTracesEnabled = true;

    public bool $otelLogsEnabled = false;

    public string $otelApiKey = '';

    public bool $hasOtelApiKey = false;

    public bool $grafanaEnabled = false;

    public string $grafanaUrl = '';

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $this->authorizePermission('integrations.manage');
        $this->loadSettings();
    }

    public function savePrometheus(): void
    {
        $this->authorizePermission('integrations.manage');
        $this->resetMessages();

        $validated = $this->validate([
            'prometheusEnabled' => ['boolean'],
            'prometheusEndpoint' => ['nullable', 'url', 'max:500'],
            'prometheusToken' => ['nullable', 'string', 'max:500'],
        ]);

        $setting = $this->getOrCreate('prometheus', ['endpoint' => rtrim((string) config('services.gateway.public_url', 'http://gateway:8080'), '/').'/metrics']);
        $secret = $setting->secret ?? [];
        if (trim((string) $validated['prometheusToken']) !== '') {
            $secret['bearer_token'] = trim((string) $validated['prometheusToken']);
        }

        $setting->update([
            'enabled' => $validated['prometheusEnabled'],
            'config' => ['endpoint' => $validated['prometheusEndpoint'] ?: null],
            'secret' => $secret,
            'updated_by' => Auth::id(),
        ]);

        $this->prometheusToken = '';
        $this->hasPrometheusToken = $setting->hasSecret('bearer_token');
        $this->audit('integration.updated', 'integration_setting', $setting->id, ['key' => 'prometheus', 'enabled' => $setting->enabled]);
        $this->feedbackMessage = __('integrations.saved');
    }

    public function testPrometheus(): void
    {
        $this->authorizePermission('integrations.manage');
        $this->resetMessages();

        $setting = $this->getOrCreate('prometheus', ['endpoint' => rtrim((string) config('services.gateway.public_url', 'http://gateway:8080'), '/').'/metrics']);
        $endpoint = (string) ($setting->config['endpoint'] ?? '');
        if ($endpoint === '') {
            $this->errorMessage = __('integrations.endpoint_required');

            return;
        }

        try {
            $request = Http::timeout(5);
            if ($setting->hasSecret('bearer_token')) {
                $request = $request->withToken((string) $setting->getSecretValue('bearer_token'));
            }
            $response = $request->get($endpoint);
            if ($response->successful() && str_contains($response->body(), 'gogate_gateway_up')) {
                $setting->update(['last_status' => 'ok', 'last_error' => null, 'last_tested_at' => now()]);
                $this->feedbackMessage = __('integrations.test_success');
            } else {
                $error = 'HTTP '.$response->status();
                $setting->update(['last_status' => 'error', 'last_error' => $error, 'last_tested_at' => now()]);
                $this->errorMessage = __('integrations.test_failed', ['error' => $error]);
            }
        } catch (Throwable $exception) {
            $error = substr($exception->getMessage(), 0, 250);
            $setting->update(['last_status' => 'error', 'last_error' => $error, 'last_tested_at' => now()]);
            $this->errorMessage = __('integrations.test_failed', ['error' => $error]);
        }
    }

    public function saveOtel(): void
    {
        $this->authorizePermission('integrations.manage');
        $this->resetMessages();

        $validated = $this->validate([
            'otelEnabled' => ['boolean'],
            'otelEndpoint' => ['nullable', 'url', 'max:500'],
            'otelProtocol' => ['required', 'in:http/protobuf,grpc'],
            'otelTracesEnabled' => ['boolean'],
            'otelLogsEnabled' => ['boolean'],
            'otelApiKey' => ['nullable', 'string', 'max:500'],
        ]);

        $setting = $this->getOrCreate('opentelemetry');
        $secret = $setting->secret ?? [];
        if (trim((string) $validated['otelApiKey']) !== '') {
            $secret['api_key'] = trim((string) $validated['otelApiKey']);
        }

        $setting->update([
            'enabled' => $validated['otelEnabled'],
            'config' => [
                'endpoint' => $validated['otelEndpoint'] ?: null,
                'protocol' => $validated['otelProtocol'],
                'traces_enabled' => $validated['otelTracesEnabled'],
                'logs_enabled' => $validated['otelLogsEnabled'],
            ],
            'secret' => $secret,
            'updated_by' => Auth::id(),
        ]);

        $this->otelApiKey = '';
        $this->hasOtelApiKey = $setting->hasSecret('api_key');
        $this->audit('integration.updated', 'integration_setting', $setting->id, ['key' => 'opentelemetry', 'enabled' => $setting->enabled]);
        $this->feedbackMessage = __('integrations.saved');
    }

    public function saveGrafana(): void
    {
        $this->authorizePermission('integrations.manage');
        $this->resetMessages();

        $validated = $this->validate([
            'grafanaEnabled' => ['boolean'],
            'grafanaUrl' => ['nullable', 'url', 'max:500'],
        ]);

        $setting = $this->getOrCreate('grafana');
        $setting->update([
            'enabled' => $validated['grafanaEnabled'],
            'config' => ['url' => $validated['grafanaUrl'] ?: null],
            'updated_by' => Auth::id(),
        ]);

        $this->audit('integration.updated', 'integration_setting', $setting->id, ['key' => 'grafana', 'enabled' => $setting->enabled]);
        $this->feedbackMessage = __('integrations.saved');
    }

    public function render(): View
    {
        $this->authorizePermission('integrations.manage');

        return view('livewire.integrations.index', [
            'prometheus' => $this->getOrCreate('prometheus', ['endpoint' => rtrim((string) config('services.gateway.public_url', 'http://gateway:8080'), '/').'/metrics']),
            'otel' => $this->getOrCreate('opentelemetry'),
            'grafana' => $this->getOrCreate('grafana'),
        ]);
    }

    private function loadSettings(): void
    {
        $prometheus = $this->getOrCreate('prometheus', ['endpoint' => rtrim((string) config('services.gateway.public_url', 'http://gateway:8080'), '/').'/metrics']);
        $this->prometheusEnabled = $prometheus->enabled;
        $this->prometheusEndpoint = (string) ($prometheus->config['endpoint'] ?? '');
        $this->hasPrometheusToken = $prometheus->hasSecret('bearer_token');

        $otel = $this->getOrCreate('opentelemetry');
        $this->otelEnabled = $otel->enabled;
        $this->otelEndpoint = (string) ($otel->config['endpoint'] ?? '');
        $this->otelProtocol = (string) ($otel->config['protocol'] ?? 'http/protobuf');
        $this->otelTracesEnabled = (bool) ($otel->config['traces_enabled'] ?? true);
        $this->otelLogsEnabled = (bool) ($otel->config['logs_enabled'] ?? false);
        $this->hasOtelApiKey = $otel->hasSecret('api_key');

        $grafana = $this->getOrCreate('grafana');
        $this->grafanaEnabled = $grafana->enabled;
        $this->grafanaUrl = (string) ($grafana->config['url'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $defaultConfig
     */
    private function getOrCreate(string $key, array $defaultConfig = []): IntegrationSetting
    {
        return IntegrationSetting::query()->firstOrCreate(
            ['key' => $key],
            ['enabled' => false, 'config' => $defaultConfig]
        );
    }

    private function resetMessages(): void
    {
        $this->feedbackMessage = null;
        $this->errorMessage = null;
    }
}
