<div class="space-y-6">
    <div>
        <h2 class="text-lg font-semibold text-white">{{ __('slack.title') }}</h2>
        <p class="text-sm text-slate-400">{{ __('slack.description') }}</p>
    </div>

    @if ($feedbackMessage)
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">{{ $feedbackMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">{{ $errorMessage }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <form wire:submit="save" class="rounded-xl border border-slate-800 bg-slate-900/70 p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-semibold text-white">{{ __('slack.configuration') }}</h3>
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-medium {{ $settings->last_status === 'ok' ? 'bg-emerald-500/15 text-emerald-300' : ($settings->last_status === 'error' ? 'bg-rose-500/15 text-rose-300' : 'bg-slate-800 text-slate-400') }}">
                    {{ $settings->last_status ? strtoupper($settings->last_status) : __('integrations.not_tested') }}
                </span>
            </div>

            <label class="flex items-center gap-2 text-xs text-slate-300">
                <input type="checkbox" wire:model="enabled" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                <span>{{ __('slack.enabled') }}</span>
            </label>

            <div>
                <label class="mb-1 block text-xs font-medium text-slate-300">
                    {{ __('slack.webhook_url') }}
                    @if ($hasWebhook)
                        <span class="ml-1 text-emerald-400">({{ __('integrations.secret_configured') }})</span>
                    @endif
                </label>
                <input type="password" wire:model="webhookUrl" placeholder="https://hooks.slack.com/services/..."
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white focus:border-cyan-500 focus:outline-none">
                <p class="mt-1 text-[11px] text-slate-500">{{ __('slack.webhook_encrypted_hint') }}</p>
                @error('webhookUrl') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('slack.min_severity') }}</label>
                    <select wire:model="minSeverity" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                        <option value="info">INFO</option>
                        <option value="warning">WARNING</option>
                        <option value="critical">CRITICAL</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('slack.throttle_seconds') }}</label>
                    <input type="number" min="10" max="3600" wire:model="throttleSeconds"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                </div>
            </div>

            <div>
                <p class="mb-2 text-xs font-medium text-slate-300">{{ __('slack.categories') }}</p>
                <div class="space-y-1.5">
                    @foreach ($availableCategories as $category)
                        <label class="flex items-center gap-2 text-xs text-slate-300">
                            <input type="checkbox" wire:model="categories" value="{{ $category }}" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                            <span class="font-mono">{{ $category }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            @if ($settings->last_error)
                <p class="rounded border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-300">{{ $settings->last_error }}</p>
            @endif

            <div class="flex items-center gap-3">
                <button type="submit" class="rounded-lg bg-cyan-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-cyan-400">{{ __('common.save') }}</button>
                <button type="button" wire:click="sendTest" class="rounded-lg border border-slate-700 px-4 py-2 text-xs text-slate-300 hover:bg-slate-800">{{ __('slack.send_test') }}</button>
            </div>
        </form>

        <div class="lg:col-span-2 rounded-xl border border-slate-800 bg-slate-900/70 p-6">
            <h3 class="mb-4 text-sm font-semibold text-white">{{ __('slack.recent_deliveries') }}</h3>
            @if ($deliveries->isEmpty())
                <p class="text-sm text-slate-500">{{ __('slack.no_deliveries') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-800 text-slate-400">
                            <tr>
                                <th class="py-2 pr-4">{{ __('slack.event') }}</th>
                                <th class="py-2 pr-4">{{ __('common.severity') }}</th>
                                <th class="py-2 pr-4">{{ __('common.status') }}</th>
                                <th class="py-2 pr-4">{{ __('common.attempts') }}</th>
                                <th class="py-2 pr-4">{{ __('slack.error') }}</th>
                                <th class="py-2">{{ __('slack.date') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/60">
                            @foreach ($deliveries as $delivery)
                                <tr>
                                    <td class="py-2.5 pr-4 font-mono text-cyan-300">{{ $delivery->event_type }}</td>
                                    <td class="py-2.5 pr-4 uppercase text-slate-300">{{ $delivery->severity }}</td>
                                    <td class="py-2.5 pr-4">
                                        <span class="rounded px-2 py-0.5 text-[11px] {{ $delivery->status === 'sent' ? 'bg-emerald-500/15 text-emerald-300' : ($delivery->status === 'failed' ? 'bg-rose-500/15 text-rose-300' : 'bg-slate-800 text-slate-400') }}">
                                            {{ $delivery->status }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 pr-4 text-slate-400">{{ $delivery->attempts }}</td>
                                    <td class="py-2.5 pr-4 max-w-56 truncate text-rose-300" title="{{ $delivery->error_message }}">{{ $delivery->error_message ?: '—' }}</td>
                                    <td class="py-2.5 text-slate-500">{{ $delivery->created_at?->format('Y-m-d H:i:s') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
