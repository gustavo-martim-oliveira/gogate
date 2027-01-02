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
                    <input type="text" wire:model="description" placeholder="{{ __('api_clients.description_placeholder') }}"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                    @error('description') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>
            </div>

            <label class="flex items-center gap-2 text-xs text-slate-300">
                <input type="checkbox" wire:model="isActive" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                <span>{{ __('api_clients.active') }}</span>
            </label>

            <div class="rounded-lg border border-slate-800 bg-slate-950/60 p-4 space-y-3">
                <div class="flex flex-col gap-1">
                    <label class="flex items-center gap-2 text-xs font-medium text-slate-200">
                        <input type="checkbox" wire:model.live="policyEnabled" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                        <span>{{ __('api_clients.policy_enabled') }}</span>
                    </label>
                    <p class="text-[11px] text-slate-400">{{ __('api_clients.policy_description') }}</p>
                </div>

                @if ($policyEnabled)
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('api_clients.allowed_upstream_ids') }}</label>
                            <input type="text" wire:model="allowedUpstreamIds" placeholder="1, 2"
                                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                            @error('allowedUpstreamIds') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('api_clients.allowed_route_ids') }}</label>
                            <input type="text" wire:model="allowedRouteIds" placeholder="10, 12"
                                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                            @error('allowedRouteIds') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('api_clients.allowed_methods') }}</label>
                        <input type="text" wire:model="allowedMethods" placeholder="GET, POST"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                        @error('allowedMethods') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('api_clients.allowed_paths') }}</label>
                        <textarea wire:model="allowedPaths" rows="3" placeholder="/api/orders/{id}&#10;/api/orders/*"
                                  class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none"></textarea>
                        <p class="mt-1 text-[11px] text-slate-500">{{ __('api_clients.path_pattern_hint') }}</p>
                        @error('allowedPaths') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                @endif
            </div>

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
                            <th class="py-2 pr-4">{{ __('api_clients.policy') }}</th>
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
                                    @if ($client->policy && $client->policy->is_active)
                                        <span class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-medium text-amber-300">
                                            {{ __('api_clients.policy_active') }}
                                        </span>
                                    @else
                                        <span class="rounded-full bg-slate-800 px-2 py-0.5 text-[11px] font-medium text-slate-400">
                                            {{ __('api_clients.policy_unrestricted') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $client->is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $client->is_active ? __('common.active') : __('common.inactive') }}
                                    </span>
                                </td>
                                <td class="py-3 text-right">
                                    @can('api_clients.manage')
                                    <div class="inline-flex items-center gap-2">
                                        @if ($client->policy)
                                            <button wire:click="togglePolicy({{ $client->id }})" class="text-amber-300 hover:text-amber-200">
                                                {{ $client->policy->is_active ? __('api_clients.policy_disable') : __('api_clients.policy_enable') }}
                                            </button>
                                        @endif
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
