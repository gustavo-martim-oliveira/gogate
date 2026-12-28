<div class="space-y-6">
    @if ($feedbackMessage)
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            {{ $feedbackMessage }}
        </div>
    @endif

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <h2 class="mb-4 text-sm font-semibold text-white">
            {{ $editingId ? 'Edit Gateway Route' : 'New Gateway Route' }}
        </h2>

        <form wire:submit="save" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">Route Name</label>
                    <input type="text" wire:model="name" placeholder="users-api"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                    @error('name') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">Path Pattern</label>
                    <input type="text" wire:model="path" placeholder="/api/users/*"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                    @error('path') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">Upstream</label>
                    <select wire:model.live="upstreamId"
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                        <option value="">Select upstream...</option>
                        @foreach ($upstreams as $upstream)
                            <option value="{{ $upstream->id }}">{{ $upstream->name }}{{ $upstream->require_api_key ? ' (API Key)' : '' }}{{ $upstream->is_active ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </select>
                    @error('upstreamId') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">Rate Limit Policy</label>
                    <select wire:model="rateLimitPolicyId"
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                        <option value="">None</option>
                        @foreach ($policies as $policy)
                            <option value="{{ $policy->id }}">{{ $policy->name }} ({{ $policy->max_requests }}/{{ $policy->window_seconds }}s)</option>
                        @endforeach
                    </select>
                    @error('rateLimitPolicyId') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label class="mb-2 block text-xs font-medium text-slate-300">Allowed HTTP Methods</label>
                <div class="flex flex-wrap gap-3">
                    @foreach ($availableMethods as $method)
                        <label class="inline-flex items-center gap-1.5 rounded-lg border border-slate-800 bg-slate-950 px-3 py-1.5 text-xs text-slate-300">
                            <input type="checkbox" value="{{ $method }}" wire:model="methods" class="rounded border-slate-700 bg-slate-900 text-cyan-500">
                            <span class="font-mono">{{ $method }}</span>
                        </label>
                    @endforeach
                </div>
                @error('methods') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-wrap items-center gap-6">
                <label class="flex items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" wire:model="stripPrefix" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>Strip matched prefix before forwarding</span>
                </label>

                <label class="flex items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" wire:model="isActive" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>Route active</span>
                </label>

                <label class="flex items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" wire:model="requireApiKey" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>Exigir API Key nesta rota</span>
                </label>
            </div>

            <div class="rounded-lg border border-slate-800 bg-slate-950/70 px-3 py-2 text-xs">
                @if ($requireApiKey || $selectedUpstreamRequiresApiKey)
                    <span class="font-medium text-amber-300">Proteção efetiva: Protegido.</span>
                    @if ($selectedUpstreamRequiresApiKey && ! $requireApiKey)
                        <span class="text-slate-400"> Herdada do Upstream selecionado; desativar a opção da rota não remove essa proteção.</span>
                    @elseif ($requireApiKey)
                        <span class="text-slate-400"> Exigida por esta rota.</span>
                    @endif
                @else
                    <span class="font-medium text-slate-300">Proteção efetiva: Público.</span>
                @endif
            </div>

            <div class="flex items-center gap-3">
                <button type="submit"
                        class="rounded-lg bg-cyan-500 px-4 py-2 text-xs font-semibold text-slate-950 transition hover:bg-cyan-400">
                    {{ $editingId ? 'Update Route' : 'Create Route' }}
                </button>
                @if ($editingId)
                    <button type="button" wire:click="cancelEdit"
                            class="rounded-lg border border-slate-700 px-4 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800">
                        Cancel
                    </button>
                @endif
            </div>
        </form>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-sm font-semibold text-white">Routes</h2>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search by name or path..."
                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none sm:w-64">
        </div>

        @if ($routes->isEmpty())
            <p class="text-sm text-slate-500">No routes found.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">Name</th>
                            <th class="py-2 pr-4">Path</th>
                            <th class="py-2 pr-4">Methods</th>
                            <th class="py-2 pr-4">Upstream</th>
                            <th class="py-2 pr-4">Autenticação</th>
                            <th class="py-2 pr-4">Rate Limit</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach ($routes as $route)
                            <tr>
                                @php
                                    $upstreamRequiresApiKey = (bool) $route->upstream?->require_api_key;
                                    $authenticationRequired = $route->require_api_key || $upstreamRequiresApiKey;
                                @endphp
                                <td class="py-3 pr-4 font-medium text-white">
                                    {{ $route->name }}
                                    @if ($route->strip_prefix)
                                        <span class="ml-1 rounded bg-slate-800 px-1.5 py-0.5 text-[10px] text-slate-400">strip</span>
                                    @endif
                                </td>
                                <td class="py-3 pr-4 font-mono text-cyan-300">{{ $route->path }}</td>
                                <td class="py-3 pr-4 font-mono text-slate-300">{{ implode(', ', $route->methods ?? []) }}</td>
                                <td class="py-3 pr-4 text-slate-300">{{ $route->upstream?->name ?? '—' }}</td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $authenticationRequired ? 'bg-amber-500/15 text-amber-300' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $authenticationRequired ? 'Protegido' : 'Público' }}
                                    </span>
                                    @if ($authenticationRequired && $upstreamRequiresApiKey && ! $route->require_api_key)
                                        <span class="ml-1 text-[10px] text-slate-500">Herdado</span>
                                    @endif
                                </td>
                                <td class="py-3 pr-4 text-slate-400">{{ $route->rateLimitPolicy?->name ?? 'None' }}</td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $route->is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $route->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="py-3 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <button wire:click="toggleActive({{ $route->id }})" class="text-slate-400 hover:text-white">
                                            {{ $route->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                        <button wire:click="edit({{ $route->id }})" class="text-cyan-300 hover:text-cyan-200">
                                            Edit
                                        </button>
                                        @if ($confirmingDeleteId === $route->id)
                                            <button wire:click="delete({{ $route->id }})" class="rounded bg-rose-600 px-2 py-0.5 font-semibold text-white">
                                                Confirm
                                            </button>
                                        @else
                                            <button wire:click="confirmDelete({{ $route->id }})" class="text-rose-400 hover:text-rose-300">
                                                Delete
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $routes->links() }}
            </div>
        @endif
    </div>
</div>
