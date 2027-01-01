<div class="space-y-6">
    @if ($feedbackMessage)
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            {{ $feedbackMessage }}
        </div>
    @endif

    @can('rate_limits.manage')
    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <h2 class="mb-4 text-sm font-semibold text-white">
            {{ $editingId ? __('rate_limits.edit') : __('rate_limits.new') }}
        </h2>

        <form wire:submit="save" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('rate_limits.name') }}</label>
                    <input type="text" wire:model="name" placeholder="standard-100-rpm"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                    @error('name') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('rate_limits.max_requests') }}</label>
                    <input type="number" min="1" wire:model="maxRequests"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                    @error('maxRequests') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('rate_limits.window') }}</label>
                    <input type="number" min="1" max="86400" wire:model="windowSeconds"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                    @error('windowSeconds') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>
            </div>

            <label class="flex items-center gap-2 text-xs text-slate-300">
                <input type="checkbox" wire:model="isActive" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                <span>{{ __('rate_limits.active') }}</span>
            </label>

            <div class="flex items-center gap-3">
                <button type="submit"
                        class="rounded-lg bg-cyan-500 px-4 py-2 text-xs font-semibold text-slate-950 transition hover:bg-cyan-400">
                    {{ $editingId ? __('common.update') : __('common.save') }}
                </button>
                @if ($editingId)
                    <button type="button" wire:click="cancelEdit"
                            class="rounded-lg border border-slate-700 px-4 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800">
                        {{ __('common.cancel') }}
                    </button>
                @endif
            </div>
        </form>
    </div>
    @endcan

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <h2 class="mb-4 text-sm font-semibold text-white">{{ __('rate_limits.title') }}</h2>

        @if ($policies->isEmpty())
            <p class="text-sm text-slate-500">{{ __('rate_limits.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">{{ __('common.name') }}</th>
                            <th class="py-2 pr-4">{{ __('common.quota') }}</th>
                            <th class="py-2 pr-4">{{ __('common.attached_routes') }}</th>
                            <th class="py-2 pr-4">{{ __('common.status') }}</th>
                            <th class="py-2 text-right">{{ __('common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach ($policies as $policy)
                            <tr>
                                <td class="py-3 pr-4 font-medium text-white">{{ $policy->name }}</td>
                                <td class="py-3 pr-4 font-mono text-cyan-300">{{ $policy->max_requests }} req / {{ $policy->window_seconds }}s</td>
                                <td class="py-3 pr-4 text-slate-300">{{ $policy->routes_count }}</td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $policy->is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $policy->is_active ? __('common.active') : __('common.inactive') }}
                                    </span>
                                </td>
                                <td class="py-3 text-right">
                                    @can('rate_limits.manage')
                                    <div class="inline-flex items-center gap-2">
                                        <button wire:click="toggleActive({{ $policy->id }})" class="text-slate-400 hover:text-white">
                                            {{ $policy->is_active ? __('common.disable') : __('common.enable') }}
                                        </button>
                                        <button wire:click="edit({{ $policy->id }})" class="text-cyan-300 hover:text-cyan-200">
                                            {{ __('common.edit') }}
                                        </button>
                                        @if ($confirmingDeleteId === $policy->id)
                                            <button wire:click="delete({{ $policy->id }})" class="rounded bg-rose-600 px-2 py-0.5 font-semibold text-white">
                                                {{ __('common.confirm') }}
                                            </button>
                                        @else
                                            <button wire:click="confirmDelete({{ $policy->id }})" class="text-rose-400 hover:text-rose-300">
                                                {{ __('common.delete') }}
                                            </button>
                                        @endif
                                    </div>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $policies->links() }}
            </div>
        @endif
    </div>
</div>
