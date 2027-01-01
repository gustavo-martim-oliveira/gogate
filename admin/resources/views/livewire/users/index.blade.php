<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-lg font-semibold text-white">{{ __('users.title') }}</h2>
            <p class="text-sm text-slate-400">{{ __('users.description') }}</p>
        </div>
    </div>

    @if ($feedbackMessage)<div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-300">{{ $feedbackMessage }}</div>@endif
    @if ($errorMessage)<div class="rounded-lg border border-rose-500/30 bg-rose-500/10 p-3 text-sm text-rose-300">{{ $errorMessage }}</div>@endif

    @php
        $canSaveUser = $editingId ? auth()->user()?->can('users.update') : auth()->user()?->can('users.create');
    @endphp
    <div class="grid gap-6 lg:grid-cols-3">
        @if ($canSaveUser)
        <form wire:submit="save" class="rounded-xl border border-slate-800 bg-slate-900/70 p-5 space-y-4">
            <h3 class="text-sm font-semibold text-white">{{ $editingId ? __('users.edit') : __('users.new') }}</h3>
            <input wire:model="name" placeholder="{{ __('users.name') }}" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
            <input wire:model="email" type="email" placeholder="{{ __('users.email') }}" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
            <input wire:model="password" type="password" placeholder="{{ $editingId ? __('users.new_password') : __('users.password') }}" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
            <label class="flex items-center gap-2 text-sm text-slate-300"><input type="checkbox" wire:model="isAdmin" class="rounded border-slate-600"> {{ __('users.active_account') }}</label>
            <div>
                <p class="mb-2 text-xs font-medium text-slate-400">{{ __('users.roles') }}</p>
                @foreach ($roles as $role)
                    <label class="mb-1 flex items-center gap-2 text-sm text-slate-300">
                        <input type="checkbox" wire:model="selectedRoles" value="{{ $role->name }}" class="rounded border-slate-600">
                        {{ $role->name }}
                    </label>
                @endforeach
            </div>
            <button type="submit" class="rounded-lg bg-cyan-500 px-4 py-2 text-sm font-semibold text-slate-950">{{ __('common.save') }}</button>
        </form>
        @endif

        <div class="{{ $canSaveUser ? 'lg:col-span-2' : 'lg:col-span-3' }} rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <input wire:model.live.debounce.300ms="search" placeholder="{{ __('users.search') }}" class="mb-4 w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400"><tr><th class="py-2">{{ __('users.user') }}</th><th>{{ __('users.roles') }}</th><th>{{ __('users.last_login') }}</th><th>{{ __('common.status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-slate-800/60">
                    @foreach ($users as $user)
                        <tr>
                            <td class="py-3"><span class="block text-slate-200">{{ $user->name }}</span><span class="text-slate-500">{{ $user->email }}</span></td>
                            <td class="py-3 text-slate-400">{{ $user->getRoleNames()->implode(', ') ?: '—' }}</td>
                            <td class="py-3 text-slate-400">{{ $user->last_login_at?->diffForHumans() ?? __('users.never') }}</td>
                            <td class="py-3"><span class="{{ $user->is_admin ? 'text-emerald-400' : 'text-slate-500' }}">{{ $user->is_admin ? __('common.active') : __('common.inactive') }}</span></td>
                            <td class="py-3 text-right">
                                @can('users.update')
                                    <button wire:click="edit({{ $user->id }})" class="mr-2 text-cyan-400">{{ __('common.edit') }}</button>
                                @endcan
                                @if (! auth()->user()->is($user))
                                    @can('users.update')
                                        <button wire:click="toggleActive({{ $user->id }})" class="mr-2 text-amber-400">{{ __('common.toggle') }}</button>
                                    @endcan
                                    @can('users.delete')
                                        <button wire:click="deleteUser({{ $user->id }})" wire:confirm="{{ __('users.remove_confirm') }}" class="text-rose-400">{{ __('common.delete') }}</button>
                                    @endcan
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
