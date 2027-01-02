<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-lg font-semibold text-white">{{ __('gateway_logs.title') }}</h2>
            <p class="text-sm text-slate-400">{{ __('gateway_logs.description') }}</p>
        </div>
        <select wire:model.live="period" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <option value="15m">{{ __('dashboard.period_15m') }}</option>
            <option value="1h">{{ __('dashboard.period_1h') }}</option>
            <option value="24h">{{ __('dashboard.period_24h') }}</option>
            <option value="7d">{{ __('dashboard.period_7d') }}</option>
        </select>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
        @foreach([
            __('gateway_logs.total') => $metrics['total'],
            __('gateway_logs.success') => $metrics['successes'],
            __('gateway_logs.errors') => $metrics['errors'],
            __('gateway_logs.error_rate') => $metrics['error_rate'].'%',
            __('gateway_logs.average_latency') => $metrics['average_latency_ms'].' ms',
            __('common.failover') => $metrics['failovers'],
        ] as $label => $value)
            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-4">
                <p class="text-xs uppercase text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-xl font-semibold text-white">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5 lg:col-span-2">
            <h3 class="mb-3 text-sm font-semibold text-white">{{ __('gateway_logs.requests_by_interval') }}</h3>
            @if (empty($timeSeries))
                <p class="text-sm text-slate-500">{{ __('gateway_logs.no_period_records') }}</p>
            @else
                @foreach ($timeSeries as $point)
                    @php $width = $metrics['total'] > 0 ? min(100, $point['total'] / max(1, $metrics['total']) * 100) : 0; @endphp
                    <div class="mb-2 flex items-center gap-3 text-xs">
                        <span class="w-32 text-slate-500">{{ $point['bucket'] }}</span>
                        <div class="h-2 flex-1 rounded bg-slate-800"><div class="h-2 rounded bg-cyan-500" style="width: {{ $width }}%"></div></div>
                        <span class="w-12 text-right text-slate-300">{{ $point['total'] }}</span>
                    </div>
                @endforeach
            @endif
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <h3 class="mb-3 text-sm font-semibold text-white">{{ __('gateway_logs.http_codes') }}</h3>
            @forelse ($httpCodes as $item)
                <div class="mb-2 flex justify-between text-xs"><span class="text-slate-400">{{ $item['code'] }}</span><span class="text-white">{{ $item['total'] }}</span></div>
            @empty
                <p class="text-sm text-slate-500">{{ __('common.no_data') }}</p>
            @endforelse
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <h3 class="mb-3 text-sm font-semibold text-white">{{ __('gateway_logs.http_methods') }}</h3>
            @forelse ($methods as $item)
                <div class="mb-2 flex justify-between text-xs"><span class="text-slate-400">{{ $item['method'] }}</span><span class="text-white">{{ $item['total'] }}</span></div>
            @empty
                <p class="text-sm text-slate-500">Sem dados.</p>
            @endforelse
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5 lg:col-span-2">
            <h3 class="mb-3 text-sm font-semibold text-white">{{ __('gateway_logs.requests_by_upstream') }}</h3>
            @forelse ($upstreams as $item)
                <div class="mb-2 flex justify-between border-b border-slate-800 py-2 text-xs"><span class="text-slate-400">{{ $item['name'] }}</span><span class="text-white">{{ $item['total'] }}</span></div>
            @empty
                <p class="text-sm text-slate-500">Sem dados.</p>
            @endforelse
        </div>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
        <div class="mb-4 grid gap-3 md:grid-cols-3 xl:grid-cols-5">
            <input wire:model.live.debounce.300ms="requestId" placeholder="Request ID" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <select wire:model.live="method" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <option value="">{{ __('gateway_logs.all_methods') }}</option>
                @foreach(['GET','POST','PUT','PATCH','DELETE','HEAD','OPTIONS','TRACE'] as $method)
                    <option value="{{ $method }}">{{ $method }}</option>
                @endforeach
            </select>
            <input wire:model.live="status" type="number" min="100" max="599" placeholder="{{ __('dashboard.http_status_placeholder') }}" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live.debounce.300ms="routeFilter" placeholder="{{ __('gateway_logs.route') }}" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live.debounce.300ms="upstreamFilter" placeholder="{{ __('common.upstream') }}" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live.debounce.300ms="targetFilter" placeholder="{{ __('common.target') }} ({{ __('common.failover') }})" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live.debounce.300ms="apiClientFilter" placeholder="{{ __('gateway_logs.api_client') }}" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live="dateFrom" type="datetime-local" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live="dateTo" type="datetime-local" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <label class="flex items-center gap-2 text-xs text-slate-300"><input type="checkbox" wire:model.live="onlyErrors" class="rounded border-slate-600"> {{ __('gateway_logs.only_errors') }}</label>
            <label class="flex items-center gap-2 text-xs text-slate-300"><input type="checkbox" wire:model.live="onlyFailover" class="rounded border-slate-600"> {{ __('gateway_logs.only_failover') }}</label>
            <button type="button" wire:click="clearFilters" class="rounded-lg border border-slate-700 px-3 py-2 text-xs text-slate-300 hover:bg-slate-800">{{ __('common.clear_filters') }}</button>
        </div>

        @if ($logs->isEmpty())
            <p class="py-8 text-center text-sm text-slate-500">{{ __('gateway_logs.no_filters_records') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">{{ __('common.timestamp') }}</th>
                            <th class="py-2 pr-4">Request ID</th>
                            <th class="py-2 pr-4">{{ __('gateway_logs.method') }}</th>
                            <th class="py-2 pr-4">{{ __('gateway_logs.request_path') }}</th>
                            <th class="py-2 pr-4">{{ __('gateway_logs.route') }}</th>
                            <th class="py-2 pr-4">{{ __('common.upstream') }}</th>
                            <th class="py-2 pr-4">{{ __('common.target') }}</th>
                            <th class="py-2 pr-4">{{ __('common.status') }}</th>
                            <th class="py-2 pr-4">{{ __('common.latency') }}</th>
                            <th class="py-2 pr-4">{{ __('common.attempts') }}</th>
                            <th class="py-2 pr-4">{{ __('gateway_logs.api_client') }}</th>
                            <th class="py-2">{{ __('common.failover') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach ($logs as $log)
                            @php $failover = $log->failoverEvents->isNotEmpty(); @endphp
                            <tr wire:click="showDetails({{ $log->id }})" class="cursor-pointer hover:bg-slate-800/40">
                                <td class="py-3 pr-4 text-slate-500">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td class="py-3 pr-4 font-mono text-cyan-300">{{ $log->request_id }}</td>
                                <td class="py-3 pr-4 text-slate-300">{{ $log->method }}</td>
                                <td class="py-3 pr-4 text-slate-300">{{ $log->path }}</td>
                                <td class="py-3 pr-4 text-slate-400">{{ $log->route?->name ?? '—' }}</td>
                                <td class="py-3 pr-4 text-slate-400">{{ $log->upstream?->name ?? '—' }}</td>
                                <td class="py-3 pr-4 font-mono text-slate-400">{{ $log->target_url ?? '—' }}</td>
                                <td class="py-3 pr-4"><span class="{{ $log->response_status >= 400 ? 'text-rose-400' : 'text-emerald-400' }}">{{ $log->response_status }}</span></td>
                                <td class="py-3 pr-4 text-slate-400">{{ $log->response_time_ms }} ms</td>
                                <td class="py-3 pr-4 text-slate-400">{{ $log->attempts }}</td>
                                <td class="py-3 pr-4 text-slate-400">{{ $log->client?->name ?? '—' }}</td>
                                <td class="py-3">{{ $failover ? __('common.yes') : __('common.no') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $logs->links() }}</div>
        @endif
    </div>

    @if ($selectedLog)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 p-4">
            <div class="max-h-[85vh] w-full max-w-3xl overflow-y-auto rounded-xl border border-slate-700 bg-slate-900 p-6">
                <div class="mb-5 flex items-start justify-between">
                    <div><h3 class="text-sm font-semibold text-white">{{ __('gateway_logs.details') }}</h3><p class="mt-1 font-mono text-xs text-cyan-300">{{ $selectedLog->request_id }}</p></div>
                    <button type="button" wire:click="closeDetails" class="text-sm text-slate-400">{{ __('common.close') }}</button>
                </div>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <div><dt class="text-xs text-slate-500">{{ __('gateway_logs.method') }}</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->method }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('common.timestamp') }}</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->created_at?->toDateTimeString() }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('gateway_logs.request_path') }}</dt><dd class="mt-1 break-all text-sm text-white">{{ $selectedLog->path }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('gateway_logs.origin_ip') }}</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->ip_address ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('gateway_logs.route') }}</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->route?->name ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('common.upstream') }}</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->upstream?->name ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('common.target') }}</dt><dd class="mt-1 break-all font-mono text-sm text-white">{{ $selectedLog->target_url ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('gateway_logs.http_status') }}</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->response_status }}</dd></div>
                    @if ($selectedLog->block_reason)
                        <div><dt class="text-xs text-slate-500">{{ __('gateway_logs.block_reason') }}</dt><dd class="mt-1 text-sm text-amber-300">{{ $this->blockReasonLabel($selectedLog->block_reason) }}</dd></div>
                    @endif
                    <div><dt class="text-xs text-slate-500">{{ __('common.latency') }}</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->response_time_ms }} ms</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('common.attempts') }}</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->attempts }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('common.failover') }}</dt><dd class="mt-1 text-sm {{ $selectedLog->failover_executed ? 'text-amber-300' : 'text-slate-300' }}">{{ $selectedLog->failover_executed ? __('common.yes') : __('common.no') }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('gateway_logs.api_client') }}</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->client?->name ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('common.result') }}</dt><dd class="mt-1 text-sm {{ $selectedLog->response_status >= 400 ? 'text-rose-300' : 'text-emerald-300' }}">{{ $selectedLog->response_status >= 400 ? __('common.error') : __('common.success') }}</dd></div>
                    @if ($selectedLog->error)
                        <div class="sm:col-span-2"><dt class="text-xs text-slate-500">{{ __('common.error') }}</dt><dd class="mt-1 break-all text-sm text-rose-300">{{ $this->maskedValue($selectedLog->error) }}</dd></div>
                    @endif
                </dl>
                @if ($selectedLog->failoverEvents->isNotEmpty())
                    <div class="mt-6">
                        <h4 class="mb-3 text-xs font-semibold uppercase text-slate-400">{{ __('gateway_logs.failover_history') }}</h4>
                        <div class="space-y-2">
                            @foreach ($selectedLog->failoverEvents as $event)
                                <div class="rounded-lg border border-slate-800 p-3 text-xs">
                                    <div class="flex justify-between"><span class="text-slate-300">{{ $event->alternate_target_url ?? __('incidents.alternative_unknown') }}</span><span class="text-slate-500">{{ $event->occurred_at?->toDateTimeString() }}</span></div>
                                    <div class="mt-2 text-slate-400">{{ __('common.attempts') }}: {{ $event->attempts }} · {{ __('common.result') }}: {{ $event->result ?? '—' }}</div>
                                    @if ($event->error)
                                        <div class="mt-2 break-all text-rose-300">{{ __('common.error') }}: {{ $this->maskedValue($event->error) }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @else
                    <p class="mt-6 text-xs text-slate-500">{{ __('gateway_logs.no_failover') }}</p>
                @endif
            </div>
        </div>
    @endif
</div>
