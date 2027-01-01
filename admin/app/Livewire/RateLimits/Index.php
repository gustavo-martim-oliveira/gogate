<?php

namespace App\Livewire\RateLimits;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\RateLimitPolicy;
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

    public int $maxRequests = 100;

    public int $windowSeconds = 60;

    public bool $isActive = true;

    public ?int $confirmingDeleteId = null;

    public ?string $feedbackMessage = null;

    public function mount(): void
    {
        $this->authorizePermission('rate_limits.manage');
    }

    public function save(): void
    {
        $this->authorizePermission('rate_limits.manage');
        $this->feedbackMessage = null;

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('rate_limit_policies', 'name')->ignore($this->editingId)],
            'maxRequests' => ['required', 'integer', 'min:1', 'max:10000000'],
            'windowSeconds' => ['required', 'integer', 'min:1', 'max:86400'],
            'isActive' => ['boolean'],
        ]);

        if ($this->editingId !== null) {
            $policy = RateLimitPolicy::query()->findOrFail($this->editingId);
            $policy->update([
                'name' => $validated['name'],
                'max_requests' => $validated['maxRequests'],
                'window_seconds' => $validated['windowSeconds'],
                'is_active' => $validated['isActive'],
            ]);
            $this->audit('rate_limit.updated', 'rate_limit_policy', $policy->id, ['name' => $policy->name]);
            $this->feedbackMessage = __('notifications.policy_updated', ['name' => $policy->name]);
        } else {
            $policy = RateLimitPolicy::query()->create([
                'name' => $validated['name'],
                'max_requests' => $validated['maxRequests'],
                'window_seconds' => $validated['windowSeconds'],
                'is_active' => $validated['isActive'],
            ]);
            $this->audit('rate_limit.created', 'rate_limit_policy', $policy->id, ['name' => $policy->name]);
            $this->feedbackMessage = __('notifications.policy_created', ['name' => $policy->name]);
        }

        $this->resetForm();
    }

    public function edit(int $id): void
    {
        $this->authorizePermission('rate_limits.manage');
        $policy = RateLimitPolicy::query()->findOrFail($id);
        $this->editingId = $policy->id;
        $this->name = $policy->name;
        $this->maxRequests = $policy->max_requests;
        $this->windowSeconds = $policy->window_seconds;
        $this->isActive = $policy->is_active;
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $this->authorizePermission('rate_limits.manage');
        $policy = RateLimitPolicy::query()->findOrFail($id);
        $policy->update(['is_active' => ! $policy->is_active]);
        $this->audit('rate_limit.toggled', 'rate_limit_policy', $policy->id, ['is_active' => $policy->is_active]);
    }

    public function confirmDelete(int $id): void
    {
        $this->authorizePermission('rate_limits.manage');
        $this->confirmingDeleteId = $id;
    }

    public function delete(int $id): void
    {
        $this->authorizePermission('rate_limits.manage');
        $policy = RateLimitPolicy::query()->findOrFail($id);
        $name = $policy->name;
        $policy->delete();

        $this->audit('rate_limit.deleted', 'rate_limit_policy', $id, ['name' => $name]);
        $this->confirmingDeleteId = null;
        $this->feedbackMessage = __('notifications.policy_deleted', ['name' => $name]);
    }

    public function render(): View
    {
        $this->authorizePermission('rate_limits.manage');

        return view('livewire.rate-limits.index', [
            'policies' => RateLimitPolicy::query()
                ->withCount('routes')
                ->orderBy('name')
                ->paginate(10),
        ]);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->maxRequests = 100;
        $this->windowSeconds = 60;
        $this->isActive = true;
    }
}
