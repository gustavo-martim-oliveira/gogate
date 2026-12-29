<?php

namespace App\Livewire\Roles;

use App\Livewire\Concerns\AuthorizesAdminActions;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

#[Layout('layouts::app')]
#[Title('Roles & Permissions — GoGate')]
class Index extends Component
{
    use AuthorizesAdminActions;

    public ?int $editingId = null;

    public string $name = '';

    public array $selectedPermissions = [];

    public ?string $feedbackMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('roles.view'), 403);
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->can('roles.manage'), 403);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'selectedPermissions' => ['array'],
            'selectedPermissions.*' => ['string', 'exists:permissions,name'],
        ]);

        if ($this->editingId) {
            $role = Role::query()->findOrFail($this->editingId);
            $role->update(['name' => $validated['name']]);
        } else {
            $role = Role::findOrCreate($validated['name'], 'web');
        }
        $role->syncPermissions($validated['selectedPermissions']);
        $this->feedbackMessage = 'Perfil atualizado.';
        $this->resetForm();
    }

    public function edit(int $id): void
    {
        abort_unless(auth()->user()?->can('roles.manage'), 403);
        $role = Role::query()->findOrFail($id);
        $this->editingId = $role->id;
        $this->name = $role->name;
        $this->selectedPermissions = $role->permissions()->pluck('name')->all();
    }

    public function render(): View
    {
        abort_unless(auth()->user()?->can('roles.view'), 403);

        return view('livewire.roles.index', [
            'roles' => Role::query()->with('permissions')->orderBy('name')->get(),
            'permissions' => Permission::query()->orderBy('name')->get(),
        ]);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->selectedPermissions = [];
    }
}
