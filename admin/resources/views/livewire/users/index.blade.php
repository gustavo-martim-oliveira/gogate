<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-lg font-semibold text-white">Usuários e Permissões</h2>
            <p class="text-sm text-slate-400">Gerencie contas administrativas e perfis de acesso.</p>
        </div>
    </div>

    @if ($feedbackMessage)<div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-300">{{ $feedbackMessage }}</div>@endif
    @if ($errorMessage)<div class="rounded-lg border border-rose-500/30 bg-rose-500/10 p-3 text-sm text-rose-300">{{ $errorMessage }}</div>@endif

    <div class="grid gap-6 lg:grid-cols-3">
        <form wire:submit="save" class="rounded-xl border border-slate-800 bg-slate-900/70 p-5 space-y-4">
            <h3 class="text-sm font-semibold text-white">{{ $editingId ? 'Editar usuário' : 'Novo usuário' }}</h3>
            <input wire:model="name" placeholder="Nome" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
            <input wire:model="email" type="email" placeholder="Email" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
            <input wire:model="password" type="password" placeholder="{{ $editingId ? 'Nova senha (opcional)' : 'Senha' }}" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
            <label class="flex items-center gap-2 text-sm text-slate-300"><input type="checkbox" wire:model="isAdmin" class="rounded border-slate-600"> Conta ativa administrativamente</label>
            <div>
                <p class="mb-2 text-xs font-medium text-slate-400">Roles</p>
                @foreach ($roles as $role)
                    <label class="mb-1 flex items-center gap-2 text-sm text-slate-300">
                        <input type="checkbox" wire:model="selectedRoles" value="{{ $role->name }}" class="rounded border-slate-600">
                        {{ $role->name }}
                    </label>
                @endforeach
            </div>
            <button type="submit" class="rounded-lg bg-cyan-500 px-4 py-2 text-sm font-semibold text-slate-950">Salvar</button>
        </form>

        <div class="lg:col-span-2 rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <input wire:model.live.debounce.300ms="search" placeholder="Pesquisar usuários..." class="mb-4 w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400"><tr><th class="py-2">Usuário</th><th>Roles</th><th>Último acesso</th><th>Status</th><th></th></tr></thead>
                    <tbody class="divide-y divide-slate-800/60">
                    @foreach ($users as $user)
                        <tr>
                            <td class="py-3"><span class="block text-slate-200">{{ $user->name }}</span><span class="text-slate-500">{{ $user->email }}</span></td>
                            <td class="py-3 text-slate-400">{{ $user->getRoleNames()->implode(', ') ?: '—' }}</td>
                            <td class="py-3 text-slate-400">{{ $user->last_login_at?->diffForHumans() ?? 'Nunca' }}</td>
                            <td class="py-3"><span class="{{ $user->is_admin ? 'text-emerald-400' : 'text-slate-500' }}">{{ $user->is_admin ? 'Ativo' : 'Inativo' }}</span></td>
                            <td class="py-3 text-right">
                                <button wire:click="edit({{ $user->id }})" class="mr-2 text-cyan-400">Editar</button>
                                @if (! auth()->user()->is($user))
                                    <button wire:click="toggleActive({{ $user->id }})" class="mr-2 text-amber-400">Alternar</button>
                                    <button wire:click="deleteUser({{ $user->id }})" wire:confirm="Remover este usuário?" class="text-rose-400">Excluir</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $users->links() }}
        </div>
    </div>
</div>
