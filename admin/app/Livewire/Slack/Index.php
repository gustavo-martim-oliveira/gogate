<?php

namespace App\Livewire\Slack;

use App\Jobs\SendSlackNotificationJob;
use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\NotificationDelivery;
use App\Services\SlackNotifier;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('GoGate')]
class Index extends Component
{
    use AuthorizesAdminActions;

    public bool $enabled = false;

    public string $webhookUrl = '';

    public bool $hasWebhook = false;

    public string $minSeverity = 'warning';

    public int $throttleSeconds = 60;

    /** @var array<int, string> */
    public array $categories = [];

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public function mount(SlackNotifier $notifier): void
    {
        $this->authorizePermission('slack.manage');
        $settings = $notifier->settings();
        $config = $settings->config ?? [];

        $this->enabled = $settings->enabled;
        $this->hasWebhook = $settings->hasSecret('webhook_url');
        $this->minSeverity = (string) ($config['min_severity'] ?? 'warning');
        $this->throttleSeconds = (int) ($config['throttle_seconds'] ?? 60);
        $this->categories = array_values((array) ($config['categories'] ?? SlackNotifier::DEFAULT_CATEGORIES));
    }

    public function save(SlackNotifier $notifier): void
    {
        $this->authorizePermission('slack.manage');
        $this->resetMessages();

        $validated = $this->validate([
            'enabled' => ['boolean'],
            'webhookUrl' => ['nullable', 'url', 'starts_with:https://hooks.slack.com/', 'max:500'],
            'minSeverity' => ['required', 'in:info,warning,critical'],
            'throttleSeconds' => ['required', 'integer', 'min:10', 'max:3600'],
            'categories' => ['array'],
            'categories.*' => ['string', 'in:'.implode(',', SlackNotifier::DEFAULT_CATEGORIES)],
        ]);

        $settings = $notifier->settings();
        $secret = $settings->secret ?? [];
        if (trim((string) $validated['webhookUrl']) !== '') {
            $secret['webhook_url'] = trim((string) $validated['webhookUrl']);
        }

        $settings->update([
            'enabled' => $validated['enabled'],
            'config' => [
                'min_severity' => $validated['minSeverity'],
                'throttle_seconds' => $validated['throttleSeconds'],
                'categories' => array_values($validated['categories']),
            ],
            'secret' => $secret,
            'updated_by' => Auth::id(),
        ]);

        $this->webhookUrl = '';
        $this->hasWebhook = $settings->hasSecret('webhook_url');
        $this->audit('slack.settings_updated', 'integration_setting', $settings->id, [
            'enabled' => $settings->enabled,
            'min_severity' => $validated['minSeverity'],
            'categories' => array_values($validated['categories']),
        ]);
        $this->feedbackMessage = __('slack.saved');
    }

    public function sendTest(SlackNotifier $notifier): void
    {
        $this->authorizePermission('slack.manage');
        $this->resetMessages();

        $settings = $notifier->settings();
        if (! $settings->enabled || ! $settings->hasSecret('webhook_url')) {
            $this->errorMessage = __('slack.configure_first');

            return;
        }

        SendSlackNotificationJob::dispatch([
            'event_id' => 'slack_test_'.Str::random(16),
            'type' => 'slack_test',
            'severity' => 'info',
            'service_name' => 'gogate-control-plane',
            'error' => 'Test notification triggered by '.(Auth::user()?->email ?? 'admin'),
            'occurred_at' => now()->toIso8601String(),
        ]);

        $this->audit('slack.test_dispatched', 'integration_setting', $settings->id);
        $this->feedbackMessage = __('slack.test_dispatched');
    }

    public function render(SlackNotifier $notifier): View
    {
        $this->authorizePermission('slack.manage');

        return view('livewire.slack.index', [
            'settings' => $notifier->settings(),
            'availableCategories' => SlackNotifier::DEFAULT_CATEGORIES,
            'deliveries' => NotificationDelivery::query()
                ->where('channel', 'slack')
                ->latest('id')
                ->limit(15)
                ->get(),
        ]);
    }

    private function resetMessages(): void
    {
        $this->feedbackMessage = null;
        $this->errorMessage = null;
    }
}
