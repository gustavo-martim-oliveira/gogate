<div class="space-y-6">
    @if ($feedbackMessage)
        <div data-gogate-toast="success" class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            {{ $feedbackMessage }}
        </div>
    @endif

    @if ($errorMessage)
        <div data-gogate-toast="error" class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
            {{ $errorMessage }}
        </div>
    @endif
    @if ($targetConnectionResult)
        <div class="rounded-lg border {{ $targetConnectionResult['status'] === 'connected' ? 'border-emerald-500/30 bg-emerald-500/10' : 'border-rose-500/30 bg-rose-500/10' }} px-4 py-3 text-sm">
            <span class="{{ $targetConnectionResult['status'] === 'connected' ? 'text-emerald-300' : 'text-rose-300' }}">
                {{ __('common.status') }}: {{ $targetConnectionResult['status'] }} · {{ $targetConnectionResult['latency_ms'] }} ms
            </span>
            @if ($targetConnectionResult['error'])
                <span class="ml-2 text-xs text-slate-300">{{ $targetConnectionResult['error'] }}</span>
            @endif
        </div>
    @endif

    @can('upstreams.manage')
    <div class="grid gap-6 xl:grid-cols-2">
        <!-- Upstream Form -->
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
            <h2 class="mb-4 text-sm font-semibold text-white">
                {{ $editingId ? __('upstreams.edit_upstream') : __('upstreams.new_upstream') }}
            </h2>

            <form wire:submit="saveUpstream" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('upstreams.name') }}</label>
                        <input type="text" wire:model="name" placeholder="users-service"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                        @error('name') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('upstreams.algorithm') }}</label>
                        <select wire:model="algorithm"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                            @foreach ($algorithms as $algo)
                                <option value="{{ $algo->value }}">{{ $algo->label() }}</option>
                            @endforeach
                        </select>
                        @php
                            $selectedAlgorithm = \App\Enums\LoadBalancerAlgorithm::tryFrom($algorithm);
                        @endphp
                        @if ($selectedAlgorithm)
                            <p class="mt-1 text-[11px] text-slate-500">{{ $selectedAlgorithm->description() }}</p>
                        @endif
                        @error('algorithm') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('upstreams.failback_strategy') }}</label>
                    <select wire:model="failbackStrategy"
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                        @foreach ($failbackStrategies as $strategy)
                            <option value="{{ $strategy->value }}">{{ $strategy->label() }}</option>
                        @endforeach
                    </select>
                    @php($selectedFailbackStrategy = \App\Enums\FailbackStrategy::tryFrom($failbackStrategy))
                    @if ($selectedFailbackStrategy)
                        <p class="mt-1 text-[11px] text-slate-500">{{ $selectedFailbackStrategy->description() }}</p>
                    @endif
                    @error('failbackStrategy') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('upstreams.description') }}</label>
                    <input type="text" wire:model="description" placeholder="Optional service notes"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                    @error('description') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>

                <label class="flex items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" wire:model="isActive" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>{{ __('upstreams.active') }}</span>
                </label>

                <div>
                    <label class="flex items-center gap-2 text-xs text-slate-300">
                        <input type="checkbox" wire:model="requireApiKey" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                        <span>{{ __('upstreams.require_api_key') }}</span>
                    </label>
                    <p class="mt-1 pl-6 text-xs text-slate-500">
                        {{ __('upstreams.require_hint') }}
                    </p>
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

        <!-- Target Form -->
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
            <h2 class="mb-4 text-sm font-semibold text-white">{{ __('upstreams.add_target_instance') }}</h2>

            <form wire:submit="addTarget" class="space-y-4">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('common.upstream') }}</label>
                    <select wire:model="targetUpstreamId"
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                        <option value="">{{ __('upstreams.select_upstream') }}</option>
                        @foreach ($allUpstreams as $u)
                            <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </select>
                    @error('targetUpstreamId') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-4">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('upstreams.target_url') }}</label>
                        <input type="url" wire:model="targetUrl" placeholder="http://users-service:9001"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                        @error('targetUrl') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('upstreams.weight') }}</label>
                        <input type="number" min="1" max="1000" wire:model="targetWeight"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                        @error('targetWeight') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('upstreams.priority') }}</label>
                        <input type="number" min="1" max="65535" wire:model="targetPriority"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
                        @error('targetPriority') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                </div>

                <label class="flex items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" wire:model="targetHealthy" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>{{ __('upstreams.initially_healthy') }}</span>
                </label>
                <label class="flex items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" wire:model="targetActive" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>{{ __('upstreams.target_enabled') }}</span>
                </label>

                <button type="submit"
                        class="rounded-lg bg-slate-100 px-4 py-2 text-xs font-semibold text-slate-950 transition hover:bg-white">
                    {{ __('upstreams.add_target') }}
                </button>
            </form>
        </div>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <div class="mb-4">
            <h2 class="text-sm font-semibold text-white">{{ __('upstreams.trusted_proxies_title') }}</h2>
            <p class="mt-1 text-xs text-slate-400">{{ __('upstreams.trusted_proxies_description') }}</p>
        </div>
        <form wire:submit="saveTrustedProxies" class="space-y-3">
            <label class="flex items-center gap-2 text-xs text-slate-300">
                <input type="checkbox" wire:model="trustedProxiesEnabled" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                <span>{{ __('upstreams.trusted_proxies_enabled') }}</span>
            </label>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('upstreams.trusted_proxies_cidrs') }}</label>
                <textarea wire:model="trustedProxiesCidrs" rows="4" placeholder="10.0.0.0/8&#10;192.168.1.10"
                          class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none"></textarea>
                <p class="mt-1 text-[11px] text-slate-500">{{ __('upstreams.trusted_proxies_hint') }}</p>
                @error('trustedProxiesCidrs') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="rounded-lg bg-cyan-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-cyan-400">
                {{ __('common.save') }}
            </button>
        </form>
    </div>

    @if ($editingTargetId)
        <div class="rounded-xl border border-cyan-500/30 bg-slate-900/70 p-6">
            <h2 class="mb-4 text-sm font-semibold text-white">{{ __('upstreams.edit_target') }}</h2>
            <form wire:submit="updateTarget" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-4">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('upstreams.target_url') }}</label>
                        <input type="url" wire:model="editingTargetUrl"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
                        @error('editingTargetUrl') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('upstreams.weight') }}</label>
                        <input type="number" min="1" max="1000" wire:model="editingTargetWeight"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
                        @error('editingTargetWeight') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('upstreams.priority') }}</label>
                        <input type="number" min="1" max="65535" wire:model="editingTargetPriority"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
                        @error('editingTargetPriority') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                </div>

                <label class="flex items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" wire:model="editingTargetActive" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>{{ __('upstreams.target_enabled') }}</span>
                </label>

                <div class="rounded-lg border border-slate-800 p-4">
                    <label class="flex items-center gap-2 text-xs text-slate-300">
                        <input type="checkbox" wire:model.live="editingTargetRateLimitEnabled" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                        <span>{{ __('upstreams.individual_rate_limit') }}</span>
                    </label>
                    @if ($editingTargetRateLimitEnabled)
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs text-slate-400">{{ __('common.requests') }}</label>
                                <input type="number" min="1" max="1000000" wire:model="editingTargetRateLimitMaxRequests"
                                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
                                @error('editingTargetRateLimitMaxRequests') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-slate-400">{{ __('common.window_seconds') }}</label>
                                <input type="number" min="1" max="86400" wire:model="editingTargetRateLimitWindowSeconds"
                                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
                                @error('editingTargetRateLimitWindowSeconds') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <p class="mt-2 text-[11px] text-slate-500">{{ __('upstreams.cumulative_hint') }}</p>
                    @endif
                </div>

                <div class="flex items-center gap-3">
                    <button type="submit" class="rounded-lg bg-cyan-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-cyan-400">
                        {{ __('common.update') }} {{ __('common.target') }}
                    </button>
                    <button type="button" wire:click="cancelTargetEdit" class="rounded-lg border border-slate-700 px-4 py-2 text-xs text-slate-300 hover:bg-slate-800">
                        {{ __('common.cancel') }}
                    </button>
                </div>
            </form>
        </div>
    @endif
    @endcan

    <!-- Upstreams List -->
    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <h2 class="mb-4 text-sm font-semibold text-white">{{ __('upstreams.configured') }}</h2>

        @if ($upstreams->isEmpty())
            <p class="text-sm text-slate-500">{{ __('upstreams.empty') }}</p>
        @else
            <div class="space-y-4">
                @foreach ($upstreams as $upstream)
                    <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-white">{{ $upstream->name }}</span>
                                    <span class="rounded bg-slate-800 px-2 py-0.5 text-[11px] font-mono text-slate-300">
                                        {{ $upstream->algorithm->label() }}
                                    </span>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $upstream->is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $upstream->is_active ? __('common.active') : __('common.inactive') }}
                                    </span>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $upstream->require_api_key ? 'bg-amber-500/15 text-amber-300' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $upstream->require_api_key ? __('upstreams.protected') : __('upstreams.public') }}
                                    </span>
                                </div>
                                @if ($upstream->description)
                                    <p class="mt-1 text-xs text-slate-400">{{ $upstream->description }}</p>
                                @endif
                            </div>

                            @can('upstreams.manage')
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <button wire:click="selectForTargets({{ $upstream->id }})" class="rounded border border-slate-700 px-2.5 py-1 text-slate-300 hover:bg-slate-800">
                                    + {{ __('common.target') }}
                                </button>
                                <button wire:click="toggleUpstreamActive({{ $upstream->id }})" class="rounded border border-slate-700 px-2.5 py-1 text-slate-300 hover:bg-slate-800">
                                    {{ $upstream->is_active ? __('common.disable') : __('common.enable') }}
                                </button>
                                <button wire:click="editUpstream({{ $upstream->id }})" class="rounded border border-slate-700 px-2.5 py-1 text-cyan-300 hover:bg-slate-800">
                                    {{ __('common.edit') }}
                                </button>
                                @if ($confirmingDeleteId === $upstream->id)
                                    <button wire:click="deleteUpstream({{ $upstream->id }})" class="rounded bg-rose-600 px-2.5 py-1 font-semibold text-white hover:bg-rose-500">
                                        {{ __('upstreams.confirm_delete') }}
                                    </button>
                                @else
                                    <button wire:click="confirmDelete({{ $upstream->id }})" class="rounded border border-rose-500/30 px-2.5 py-1 text-rose-400 hover:bg-rose-500/10">
                                        {{ __('common.delete') }}
                                    </button>
                                @endif
                            </div>
                            @endcan
                        </div>

                        <div class="mt-3 border-t border-slate-800/80 pt-3">
                            @if ($upstream->targets->isEmpty())
                                <p class="text-xs text-amber-400">{{ __('upstreams.no_targets') }}</p>
                            @else
                                <div class="space-y-1.5">
                                    @foreach ($upstream->targets as $target)
                                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-900/90 px-3 py-2 text-xs">
                                            <div class="flex items-center gap-3">
                                                <span class="h-2 w-2 rounded-full {{ match ($target->health_state) { 'HEALTHY' => 'bg-emerald-400', 'RECOVERING' => 'bg-amber-400', 'UNHEALTHY' => 'bg-rose-500', default => 'bg-slate-500' } }}"></span>
                                                <span class="font-mono text-slate-200">{{ $target->url }}</span>
                                                <span class="text-slate-500">weight={{ $target->weight }}</span>
                                                <span class="text-slate-500">priority={{ $target->priority }}</span>
                                                <span class="{{ $target->is_active ? 'text-emerald-300' : 'text-slate-500' }}">{{ $target->health_state }}{{ $target->is_active ? '' : ' · DISABLED' }}</span>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <span class="text-slate-500">{{ $target->last_checked_at?->diffForHumans() ?? __('common.not_checked') }}</span>
                                                @if ($target->last_error)
                                                    <span title="{{ $target->last_error }}" class="max-w-40 truncate text-rose-300">{{ $target->last_error }}</span>
                                                @endif
                                                @can('upstreams.manage')
                                                @if ($upstream->failback_strategy?->value === 'manual' && $target->health_state === 'RECOVERING')
                                                    <button wire:click="reintegrateTarget({{ $target->id }})"
                                                            wire:confirm="{{ __('upstreams.confirm_reintegrate') }}"
                                                            class="text-amber-300 hover:text-amber-200">
                                                        {{ __('upstreams.reintegrate') }}
                                                    </button>
                                                @endif
                                                <button wire:click="checkTargetConnection({{ $target->id }})" class="text-cyan-300 hover:text-cyan-200">
                                                    {{ __('common.check') }}
                                                </button>
                                                <button wire:click="editTarget({{ $target->id }})" class="text-cyan-300 hover:text-cyan-200">
                                                    {{ __('common.edit') }}
                                                </button>
                                                <button wire:click="toggleTargetActive({{ $target->id }})" class="text-slate-400 hover:text-white">
                                                    {{ $target->is_active ? __('common.disable') : __('common.enable') }}
                                                </button>
                                                <button wire:click="deleteTarget({{ $target->id }})" class="text-rose-400 hover:text-rose-300">
                                                    {{ __('common.remove') }}
                                                </button>
                                                @endcan
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4">
                {{ $upstreams->links() }}
            </div>
        @endif
    </div>
</div>
