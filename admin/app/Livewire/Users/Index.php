<?php

namespace App\Livewire\Users;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

#[Layout('layouts::app')]
#[Title('Usuários e Permissões — GoGate')]
class Index extends Component
{
    use AuthorizesAdminActions, WithPagination;

    public string $search = '';

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public bool $isAdmin = true;

    public array $selectedRoles = [];

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function save(): void
    {
        $this->authorizePermission('users.create', 'users.update');
        $this->resetMessages();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingId)],
            'password' => [$this->editingId ? 'nullable' : 'required', 'string', 'min:8'],
            'isAdmin' => ['boolean'],
            'selectedRoles' => ['array'],
            'selectedRoles.*' => ['string', 'exists:roles,name'],
        ]);

        $payload = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'is_admin' => $validated['isAdmin'],
        ];
        if ($validated['password']) {
            $payload['password'] = Hash::make($validated['password']);
        }

        if ($this->editingId) {
            $user = User::query()->findOrFail($this->editingId);
            $user->update($payload);
            $action = 'user.updated';
        } else {
            $user = User::query()->create([
                ...$payload,
                'password' => $validated['password'],
            ]);
            $action = 'user.created';
        }

        $user->syncRoles($validated['selectedRoles']);
        $this->audit($action, 'user', $user->id, ['email' => $user->email]);
        $this->resetForm();
        $this->feedbackMessage = 'Usuário salvo.';
    }

    public function edit(int $id): void
    {
        $this->authorizePermission('users.update');
        $user = User::query()->findOrFail($id);
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->isAdmin = $user->is_admin;
        $this->selectedRoles = $user->getRoleNames()->values()->all();
    }

    public function toggleActive(int $id): void
    {
        $this->authorizePermission('users.update');
        $user = User::query()->findOrFail($id);
        if ($user->is(Auth::user())) {
            $this->errorMessage = 'Você não pode desativar a própria conta.';

            return;
        }
        $user->update(['is_admin' => ! $user->is_admin]);
        $this->audit('user.active_toggled', 'user', $user->id, ['is_admin' => $user->is_admin]);
    }

    public function deleteUser(int $id): void
    {
        $this->authorizePermission('users.delete');
        $user = User::query()->findOrFail($id);
        if ($user->is(Auth::user())) {
            $this->errorMessage = 'Você não pode remover a própria conta.';

            return;
        }
        $email = $user->email;
        $user->delete();
        $this->audit('user.deleted', 'user', $id, ['email' => $email]);
    }

    public function render(): View
    {
        $this->authorizePermission('users.view');

        return view('livewire.users.index', [
            'users' => User::query()
                ->when($this->search !== '', fn ($q) => $q->where(function ($query) {
                    $query->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('email', 'like', '%'.$this->search.'%');
                }))
                ->with('roles')
                ->orderBy('name')
                ->paginate(10),
            'roles' => Role::query()->orderBy('name')->get(),
        ]);
    }

    private function authorizePermission(string ...$permissions): void
    {
        foreach ($permissions as $permission) {
            if (Auth::user()?->can($permission)) {
                return;
            }
        }
        abort(403);
    }

    private function resetMessages(): void
    {
        $this->feedbackMessage = null;
        $this->errorMessage = null;
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->email = '';
        $this->password = '';
        $this->isAdmin = true;
        $this->selectedRoles = [];
    }
}
