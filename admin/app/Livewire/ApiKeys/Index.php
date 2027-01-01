<?php

namespace App\Livewire\ApiKeys;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\ApiClient;
use App\Models\ApiKey;
use App\Services\ApiKeyGenerator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::app')]
#[Title('GoGate')]
class Index extends Component
{
    use AuthorizesAdminActions, WithPagination;

    public ?int $apiClientId = null;

    public string $name = '';

    public ?string $expiresAt = null;

    public ?string $filterClientId = '';

    public ?string $generatedPlainKey = null;

    public ?int $confirmingDeleteId = null;

    public ?string $feedbackMessage = null;

    public function mount(): void
    {
        $this->authorizePermission('api_keys.manage');
    }

    public function updatingFilterClientId(): void
    {
        $this->resetPage();
    }

    public function createKey(ApiKeyGenerator $generator): void
    {
        $this->authorizePermission('api_keys.manage');
        $this->feedbackMessage = null;
        $this->generatedPlainKey = null;

        if ($this->expiresAt === '') {
            $this->expiresAt = null;
        }

        $validated = $this->validate([
            'apiClientId' => ['required', 'integer', 'exists:api_clients,id'],
            'name' => ['required', 'string', 'max:120'],
            'expiresAt' => ['nullable', 'date', 'after:now'],
        ]);

        $generated = $generator->generate();

        $apiKey = ApiKey::query()->create([
            'api_client_id' => $validated['apiClientId'],
            'name' => $validated['name'],
            'key_hash' => $generated['hash'],
            'expires_at' => $validated['expiresAt'],
            'is_active' => true,
        ]);

        // Plaintext key is displayed once and never logged or stored.
        $this->generatedPlainKey = $generated['plain'];
        $this->audit('api_key.created', 'api_key', $apiKey->id, [
            'api_client_id' => $apiKey->api_client_id,
            'name' => $apiKey->name,
        ]);

        $this->name = '';
        $this->expiresAt = null;
        $this->feedbackMessage = __('notifications.api_key_generated', ['name' => $apiKey->name]);
    }

    public function dismissPlainKey(): void
    {
        $this->generatedPlainKey = null;
    }

    public function toggleActive(int $id): void
    {
        $this->authorizePermission('api_keys.manage');
        $key = ApiKey::query()->findOrFail($id);
        $key->update(['is_active' => ! $key->is_active]);
        $this->audit('api_key.toggled', 'api_key', $key->id, ['is_active' => $key->is_active]);
    }

    public function confirmDelete(int $id): void
    {
        $this->authorizePermission('api_keys.manage');
        $this->confirmingDeleteId = $id;
    }

    public function delete(int $id): void
    {
        $this->authorizePermission('api_keys.manage');
        $key = ApiKey::query()->findOrFail($id);
        $name = $key->name;
        $key->delete();

        $this->audit('api_key.deleted', 'api_key', $id, ['name' => $name]);
        $this->confirmingDeleteId = null;
        $this->feedbackMessage = __('notifications.api_key_deleted', ['name' => $name]);
    }

    public function render(): View
    {
        $this->authorizePermission('api_keys.manage');

        $keys = ApiKey::query()
            ->with('client:id,name,is_active')
            ->when($this->filterClientId !== '', fn ($q) => $q->where('api_client_id', (int) $this->filterClientId))
            ->orderByDesc('id')
            ->paginate(10);

        return view('livewire.api-keys.index', [
            'apiKeys' => $keys,
            'clients' => ApiClient::query()->orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }
}
