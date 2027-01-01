<?php

namespace App\Livewire\Clients;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\ApiClient;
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
        ]);

        if ($this->editingId !== null) {
            $client = ApiClient::query()->findOrFail($this->editingId);
            $client->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?: null,
                'is_active' => $validated['isActive'],
            ]);
            $this->audit('client.updated', 'api_client', $client->id, ['name' => $client->name]);
            $this->feedbackMessage = __('notifications.client_updated', ['name' => $client->name]);
        } else {
            $client = ApiClient::query()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?: null,
                'is_active' => $validated['isActive'],
            ]);
            $this->audit('client.created', 'api_client', $client->id, ['name' => $client->name]);
            $this->feedbackMessage = __('notifications.client_created', ['name' => $client->name]);
        }

        $this->resetForm();
    }

    public function edit(int $id): void
    {
        $this->authorizePermission('api_clients.manage');
        $client = ApiClient::query()->findOrFail($id);
        $this->editingId = $client->id;
        $this->name = $client->name;
        $this->description = (string) ($client->description ?? '');
        $this->isActive = $client->is_active;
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
                ->withCount('apiKeys')
                ->orderBy('name')
                ->paginate(10),
        ]);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->description = '';
        $this->isActive = true;
    }
}
