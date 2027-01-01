<div class="space-y-6">
    <div>
        <h2 class="text-lg font-semibold text-white">{{ __('roles.title') }}</h2>
        <p class="text-sm text-slate-400">{{ __('roles.description') }}</p>
    </div>
    @if ($feedbackMessage)<div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-300">{{ $feedbackMessage }}</div>@endif
    <div class="grid gap-6 lg:grid-cols-3">
        @can('roles.manage')
        <form wire:submit="save" class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <input wire:model="name" placeholder="{{ __('roles.name') }}" class="mb-4 w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
            <div class="max-h-96 space-y-1 overflow-y-auto">
                @foreach ($permissions as $permission)
                    <label class="flex items-center gap-2 text-xs text-slate-300">
                        <input type="checkbox" wire:model="selectedPermissions" value="{{ $permission->name }}" class="rounded border-slate-600">
                        {{ $permission->name }}
                    </label>
                @endforeach
            </div>
            <button type="submit" class="mt-4 rounded-lg bg-cyan-500 px-4 py-2 text-sm font-semibold text-slate-950">{{ __('roles.save_role') }}</button>
        </form>
        @endcan
        <div class="{{ auth()->user()?->can('roles.manage') ? 'lg:col-span-2' : 'lg:col-span-3' }} rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            @foreach ($roles as $role)
                <div class="mb-3 rounded-lg border border-slate-800 p-4">
                    <div class="flex items-center justify-between">
                        <div><p class="text-sm font-semibold text-white">{{ $role->name }}</p><p class="mt-1 text-xs text-slate-500">{{ $role->permissions->count() }} {{ __('roles.permissions') }}</p></div>
                        @can('roles.manage')<button wire:click="edit({{ $role->id }})" class="text-xs text-cyan-400">{{ __('common.edit') }}</button>@endcan
                    </div>
                    <p class="mt-3 text-xs text-slate-400">{{ $role->permissions->pluck('name')->implode(', ') ?: __('roles.no_direct_permissions') }}</p>
                </div>
            @endforeach
        </div>
    </div>
</div>
