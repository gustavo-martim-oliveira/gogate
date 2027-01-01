<div class="space-y-6">
    @if ($feedbackMessage)
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            {{ $feedbackMessage }}
        </div>
    @endif

    @can('api_clients.manage')
    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <h2 class="mb-4 text-sm font-semibold text-white">
            {{ $editingId ? __('api_clients.edit') : __('api_clients.new') }}
        </h2>

        <form wire:submit="save" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('api_clients.name') }}</label>
                    <input type="text" wire:model="name" placeholder="partner-mobile-app"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                    @error('name') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('api_clients.description') }}</label>
                    <input type="text" wire:model="description" placeholder="Optional client description"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                    @error('description') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>
            </div>

            <label class="flex items-center gap-2 text-xs text-slate-300">
                <input type="checkbox" wire:model="isActive" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                <span>{{ __('api_clients.active') }}</span>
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
        <h2 class="mb-4 text-sm font-semibold text-white">{{ __('api_clients.title') }}</h2>

        @if ($clients->isEmpty())
            <p class="text-sm text-slate-500">{{ __('api_clients.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">{{ __('common.name') }}</th>
                            <th class="py-2 pr-4">{{ __('common.description') }}</th>
                            <th class="py-2 pr-4">{{ __('api_clients.api_keys') }}</th>
                            <th class="py-2 pr-4">{{ __('common.status') }}</th>
                            <th class="py-2 text-right">{{ __('common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach ($clients as $client)
                            <tr>
                                <td class="py-3 pr-4 font-medium text-white">{{ $client->name }}</td>
                                <td class="py-3 pr-4 text-slate-400">{{ $client->description ?: '—' }}</td>
                                <td class="py-3 pr-4 text-slate-300">{{ $client->api_keys_count }}</td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $client->is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $client->is_active ? __('common.active') : __('common.inactive') }}
                                    </span>
                                </td>
                                <td class="py-3 text-right">
                                    @can('api_clients.manage')
                                    <div class="inline-flex items-center gap-2">
                                        <button wire:click="toggleActive({{ $client->id }})" class="text-slate-400 hover:text-white">
                                            {{ $client->is_active ? __('common.disable') : __('common.enable') }}
                                        </button>
                                        <button wire:click="edit({{ $client->id }})" class="text-cyan-300 hover:text-cyan-200">
                                            {{ __('common.edit') }}
                                        </button>
                                        @if ($confirmingDeleteId === $client->id)
                                            <button wire:click="delete({{ $client->id }})" class="rounded bg-rose-600 px-2 py-0.5 font-semibold text-white">
                                                {{ __('common.confirm') }}
                                            </button>
                                        @else
                                            <button wire:click="confirmDelete({{ $client->id }})" class="text-rose-400 hover:text-rose-300">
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
                {{ $clients->links() }}
            </div>
        @endif
    </div>
</div>
