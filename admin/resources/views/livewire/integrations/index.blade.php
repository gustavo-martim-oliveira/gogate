<div class="space-y-6">
    <div>
        <h2 class="text-lg font-semibold text-white">{{ __('integrations.title') }}</h2>
        <p class="text-sm text-slate-400">{{ __('integrations.description') }}</p>
    </div>

    @if ($feedbackMessage)
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">{{ $feedbackMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">{{ $errorMessage }}</div>
    @endif

    <div class="grid gap-6 xl:grid-cols-2">
        <!-- Prometheus -->
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-white">Prometheus</h3>
                    <p class="text-xs text-slate-400">{{ __('integrations.prometheus_hint') }}</p>
                </div>
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-medium {{ $prometheus->last_status === 'ok' ? 'bg-emerald-500/15 text-emerald-300' : ($prometheus->last_status === 'error' ? 'bg-rose-500/15 text-rose-300' : 'bg-slate-800 text-slate-400') }}">
                    {{ $prometheus->last_status ? strtoupper($prometheus->last_status) : __('integrations.not_tested') }}
                </span>
            </div>

            <form wire:submit="savePrometheus" class="space-y-4">
                <label class="flex items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" wire:model="prometheusEnabled" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>{{ __('integrations.enabled') }}</span>
                </label>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('integrations.endpoint') }}</label>
                    <input type="url" wire:model="prometheusEndpoint" placeholder="http://gateway:8080/metrics"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-white focus:border-cyan-500 focus:outline-none">
                    @error('prometheusEndpoint') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">
                        {{ __('integrations.bearer_token') }}
                        @if ($hasPrometheusToken)
                            <span class="ml-2 text-emerald-400">({{ __('integrations.secret_configured') }})</span>
                        @endif
                    </label>
                    <input type="password" wire:model="prometheusToken" placeholder="{{ __('integrations.secret_placeholder') }}"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white focus:border-cyan-500 focus:outline-none">
                    @error('prometheusToken') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                </div>

                @if ($prometheus->last_error)
                    <p class="rounded border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-300">{{ $prometheus->last_error }}</p>
                @endif

                <div class="flex items-center gap-3">
                    <button type="submit" class="rounded-lg bg-cyan-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-cyan-400">{{ __('common.save') }}</button>
                    <button type="button" wire:click="testPrometheus" class="rounded-lg border border-slate-700 px-4 py-2 text-xs text-slate-300 hover:bg-slate-800">{{ __('integrations.test_connection') }}</button>
                </div>
            </form>
        </div>

        <!-- OpenTelemetry -->
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-white">OpenTelemetry (OTLP)</h3>
                    <p class="text-xs text-slate-400">{{ __('integrations.otel_hint') }}</p>
                </div>
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-medium {{ $otel->enabled ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400' }}">
                    {{ $otel->enabled ? __('common.active') : __('common.inactive') }}
                </span>
            </div>

            <form wire:submit="saveOtel" class="space-y-4">
                <label class="flex items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" wire:model="otelEnabled" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>{{ __('integrations.enabled') }}</span>
                </label>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('integrations.endpoint') }}</label>
                        <input type="url" wire:model="otelEndpoint" placeholder="http://otel-collector:4318"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-white focus:border-cyan-500 focus:outline-none">
                        @error('otelEndpoint') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('integrations.protocol') }}</label>
                        <select wire:model="otelProtocol" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                            <option value="http/protobuf">http/protobuf</option>
                            <option value="grpc">grpc</option>
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap gap-6 text-xs text-slate-300">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" wire:model="otelTracesEnabled" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                        <span>{{ __('integrations.traces') }}</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" wire:model="otelLogsEnabled" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                        <span>{{ __('integrations.logs') }}</span>
                    </label>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">
                        {{ __('integrations.api_key') }}
                        @if ($hasOtelApiKey)
                            <span class="ml-2 text-emerald-400">({{ __('integrations.secret_configured') }})</span>
                        @endif
                    </label>
                    <input type="password" wire:model="otelApiKey" placeholder="{{ __('integrations.secret_placeholder') }}"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white focus:border-cyan-500 focus:outline-none">
                </div>

                <button type="submit" class="rounded-lg bg-cyan-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-cyan-400">{{ __('common.save') }}</button>
            </form>
        </div>

        <!-- Grafana -->
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6 space-y-4 xl:col-span-2">
            <div>
                <h3 class="text-sm font-semibold text-white">Grafana</h3>
                <p class="text-xs text-slate-400">{{ __('integrations.grafana_hint') }}</p>
            </div>

            <form wire:submit="saveGrafana" class="flex flex-col gap-4 sm:flex-row sm:items-end">
                <label class="flex items-center gap-2 text-xs text-slate-300 pb-2">
                    <input type="checkbox" wire:model="grafanaEnabled" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>{{ __('integrations.enabled') }}</span>
                </label>
                <div class="flex-1">
                    <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('integrations.grafana_url') }}</label>
                    <input type="url" wire:model="grafanaUrl" placeholder="http://grafana.internal:3000"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-white focus:border-cyan-500 focus:outline-none">
                </div>
                <button type="submit" class="rounded-lg bg-cyan-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-cyan-400">{{ __('common.save') }}</button>
            </form>
        </div>
    </div>
</div>
