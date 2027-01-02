<div wire:poll.5s.keep-alive class="space-y-6">
    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-white">{{ __('dashboard.title') }}</h2>
                <p class="text-sm text-slate-400">
                    {{ __('dashboard.description') }}
                </p>
            </div>
            <span class="inline-flex w-fit items-center rounded-lg bg-cyan-500/15 px-3 py-1 text-xs font-semibold text-cyan-300 ring-1 ring-cyan-500/30">
                Fase 3 — Control Plane
            </span>
        </div>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
        <h3 class="mb-4 text-sm font-semibold text-white">{{ __('dashboard.aggregated_history') }}</h3>
        @if ($targetMetrics->isEmpty())
            <p class="text-sm text-slate-500">{{ __('dashboard.no_filtered_data') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">{{ __('dashboard.interval') }}</th>
                            <th class="py-2 pr-4">{{ __('common.target') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.requests') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.success_errors') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.average_latency') }}</th>
                            <th class="py-2 pr-4">P95</th>
                            <th class="py-2 pr-4">{{ __('dashboard.timeout_count') }}</th>
                            <th class="py-2">Failovers</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y border-slate-800/60">
                        @foreach ($targetMetrics as $metric)
                            <tr>
                                <td class="py-2.5 pr-4 text-slate-500">{{ $metric->bucket_at?->format('Y-m-d H:i') }}</td>
                                <td class="py-2.5 pr-4 font-mono text-slate-300">{{ $metric->target_url }}</td>
                                <td class="py-2.5 pr-4 text-white">{{ $metric->requests_total }}</td>
                                <td class="py-2.5 pr-4 text-slate-300">{{ $metric->successes }} / {{ $metric->errors }}</td>
                                <td class="py-2.5 pr-4 text-slate-300">{{ $metric->average_latency_ms }} ms</td>
                                <td class="py-2.5 pr-4 text-slate-300">{{ $metric->p95_latency_ms }} ms</td>
                                <td class="py-2.5 pr-4 text-rose-300">{{ $metric->timeout_count }}</td>
                                <td class="py-2.5 text-amber-300">{{ $metric->failover_attempt_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ($serviceHealth as $name => $service)
            @php
                $status = $service['status'] ?? 'UNKNOWN';
                $color = $status === 'ONLINE' ? 'text-emerald-400' : ($status === 'DEGRADED' ? 'text-amber-400' : ($status === 'OFFLINE' ? 'text-rose-400' : 'text-slate-400'));
            @endphp
            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-4">
                <p class="text-xs uppercase tracking-wider text-slate-500">{{ ucfirst($name) }}</p>
                <p class="mt-2 text-lg font-semibold {{ $color }}">{{ $status }}</p>
                <p class="mt-1 text-xs text-slate-500">
                    @if (isset($service['latency_ms'])) {{ $service['latency_ms'] }} ms · @endif
                    {{ __('dashboard.last_check_now') }}
                </p>
                @if (! empty($service['error']))<p class="mt-1 truncate text-xs text-rose-400" title="{{ $service['error'] }}">{{ $service['error'] }}</p>@endif
            </div>
        @endforeach
    </div>

    <div class="flex items-center justify-between">
        <h3 class="text-sm font-semibold text-white">{{ __('dashboard.operational_indicators') }}</h3>
        <select wire:model.live="period" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-300">
            <option value="15m">{{ __('dashboard.period_15m') }}</option>
            <option value="1h">{{ __('dashboard.period_1h') }}</option>
            <option value="24h">{{ __('dashboard.period_24h') }}</option>
            <option value="7d">{{ __('dashboard.period_7d') }}</option>
        </select>
    </div>

    <div class="grid gap-3 md:grid-cols-6">
        <select wire:model.live="upstreamFilter" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-300">
            <option value="">{{ __('dashboard.all_upstreams') }}</option>
            @foreach ($upstreamOptions as $upstream)
                <option value="{{ $upstream->id }}">{{ $upstream->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="routeFilter" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-300">
            <option value="">{{ __('dashboard.all_routes') }}</option>
            @foreach ($routeOptions as $route)
                <option value="{{ $route->id }}">{{ $route->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="clientFilter" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-300">
            <option value="">{{ __('dashboard.all_clients') }}</option>
            @foreach ($clientOptions as $client)
                <option value="{{ $client->id }}">{{ $client->name }}</option>
            @endforeach
        </select>
        <input wire:model.live.debounce.300ms="targetFilter" placeholder="{{ __('dashboard.target_url_placeholder') }}" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-300">
        <input wire:model.live.debounce.300ms="statusFilter" type="number" min="100" max="599" placeholder="{{ __('dashboard.http_status_placeholder') }}" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-300">
        <button type="button" wire:click="clearFilters" class="rounded-lg border border-slate-700 px-3 py-2 text-xs text-slate-300 hover:bg-slate-800">{{ __('common.clear_filters') }}</button>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">{{ __('dashboard.requests_period') }}</p><p class="mt-2 text-2xl font-semibold text-white">{{ $stats['recent_requests'] }}</p><p class="mt-1 text-xs text-slate-500">{{ $stats['requests_per_minute'] }} {{ __('dashboard.per_minute') }}</p></div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">{{ __('dashboard.success_errors') }}</p><p class="mt-2 text-2xl font-semibold text-emerald-300">{{ $stats['recent_successes'] }} <span class="text-sm text-slate-500">/ {{ $stats['recent_errors'] }}</span></p><p class="mt-1 text-xs text-rose-400">{{ $stats['error_rate'] }}% {{ __('dashboard.error_rate') }}</p></div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">{{ __('common.latency') }}</p><p class="mt-2 text-2xl font-semibold text-white">{{ $stats['average_latency_recent_ms'] }} ms</p><p class="mt-1 text-xs text-slate-500">P95 {{ $stats['p95_latency_ms'] ?? '—' }} ms · P99 {{ $stats['p99_latency_ms'] ?? '—' }}</p></div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">{{ __('dashboard.active_api_clients') }}</p><p class="mt-2 text-2xl font-semibold text-cyan-300">{{ $stats['clients'] }} {{ __('dashboard.clients') }}</p><p class="mt-1 text-xs text-slate-500">{{ $stats['api_keys'] }} {{ __('dashboard.api_keys_label') }} · {{ $stats['blocked_requests'] }} {{ __('dashboard.blocked_requests') }}</p></div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <h3 class="mb-4 text-sm font-semibold text-white">{{ __('dashboard.traffic_over_time') }}</h3>
            @if (empty($trafficTimeSeries))
                <p class="text-sm text-slate-500">{{ __('dashboard.no_filtered_data') }}</p>
            @else
                @php $trafficMaximum = max(1, collect($trafficTimeSeries)->max('total')); @endphp
                @foreach ($trafficTimeSeries as $point)
                    <div class="mb-2 flex items-center gap-3 text-xs">
                        <span class="w-32 truncate text-slate-500">{{ $point['bucket'] }}</span>
                        <div class="h-2 flex-1 rounded bg-slate-800">
                            <div class="h-2 rounded bg-cyan-500" style="width: {{ min(100, $point['total'] / $trafficMaximum * 100) }}%"></div>
                        </div>
                        <span class="w-16 text-right text-slate-300">{{ $point['total'] }} / {{ $point['errors'] }} {{ __('dashboard.errors') }}</span>
                    </div>
                @endforeach
            @endif
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <h3 class="mb-4 text-sm font-semibold text-white">{{ __('dashboard.target_distribution') }}</h3>
            @if (empty($targetDistribution))
                <p class="text-sm text-slate-500">{{ __('dashboard.no_target_records') }}</p>
            @else
                @php $targetMaximum = max(1, collect($targetDistribution)->max('total')); @endphp
                @foreach ($targetDistribution as $target)
                    <div class="mb-3 text-xs">
                        <div class="mb-1 flex justify-between gap-3"><span class="truncate font-mono text-slate-400">{{ $target['target_url'] }}</span><span class="text-slate-300">{{ $target['total'] }} · {{ $target['errors'] }} {{ __('dashboard.errors') }}</span></div>
                        <div class="h-2 rounded bg-slate-800"><div class="h-2 rounded bg-emerald-500" style="width: {{ min(100, $target['total'] / $targetMaximum * 100) }}%"></div></div>
                        <p class="mt-1 text-[11px] text-slate-500">{{ __('dashboard.average_latency') }} {{ $target['average_latency_ms'] }} ms</p>
                    </div>
                @endforeach
            @endif
        </div>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
        <h3 class="mb-4 text-sm font-semibold text-white">{{ __('dashboard.client_consumption') }}</h3>
        @if (empty($clientConsumption))
            <p class="text-sm text-slate-500">{{ __('dashboard.no_client_consumption') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">{{ __('api_clients.name') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.client_id') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.requests') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.success_errors') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.blocked_requests') }}</th>
                            <th class="py-2">{{ __('dashboard.average_latency') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach ($clientConsumption as $client)
                            <tr>
                                <td class="py-2.5 pr-4 font-medium text-white">{{ $client['client_name'] }}</td>
                                <td class="py-2.5 pr-4 font-mono text-slate-500">#{{ $client['api_client_id'] }}</td>
                                <td class="py-2.5 pr-4 text-white">{{ $client['total'] }}</td>
                                <td class="py-2.5 pr-4 text-slate-300">{{ $client['successes'] }} / {{ $client['errors'] }}</td>
                                <td class="py-2.5 pr-4 text-amber-300">
                                    {{ $client['blocked_total'] }}
                                    @if (($client['authorization_denied_total'] ?? 0) > 0)
                                        <span class="block text-[10px] text-rose-300">{{ __('gateway_logs.block_reason_authorization_denied') }} ({{ $client['authorization_denied_total'] }})</span>
                                    @endif
                                    @if (($client['rate_limited_total'] ?? 0) > 0)
                                        <span class="block text-[10px] text-amber-200">{{ __('gateway_logs.block_reason_rate_limit_exceeded') }} ({{ $client['rate_limited_total'] }})</span>
                                    @endif
                                </td>
                                <td class="py-2.5 text-slate-300">{{ $client['average_latency_ms'] }} ms</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
        <h3 class="mb-4 text-sm font-semibold text-white">{{ __('dashboard.client_aggregated_history') }}</h3>
        @if ($clientMetrics->isEmpty())
            <p class="text-sm text-slate-500">{{ __('dashboard.no_client_consumption') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">{{ __('dashboard.interval') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.client_id') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.requests') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.success_errors') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.blocked_requests') }}</th>
                            <th class="py-2 pr-4">{{ __('dashboard.average_latency') }}</th>
                            <th class="py-2">P95</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach ($clientMetrics as $metric)
                            <tr>
                                <td class="py-2.5 pr-4 text-slate-500">{{ $metric->bucket_at?->format('Y-m-d H:i') }}</td>
                                <td class="py-2.5 pr-4 font-mono text-slate-500">#{{ $metric->api_client_id }}</td>
                                <td class="py-2.5 pr-4 text-white">{{ $metric->requests_total }}</td>
                                <td class="py-2.5 pr-4 text-slate-300">{{ $metric->successes }} / {{ $metric->errors }}</td>
                                <td class="py-2.5 pr-4 text-amber-300">{{ $metric->blocked_total }}</td>
                                <td class="py-2.5 pr-4 text-slate-300">{{ $metric->average_latency_ms }} ms</td>
                                <td class="py-2.5 text-slate-300">{{ $metric->p95_latency_ms }} ms</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <h3 class="mb-4 text-sm font-semibold text-white">{{ __('dashboard.http_codes') }}</h3>
            @if (empty($httpCodes))
                <p class="text-sm text-slate-500">{{ __('dashboard.no_history') }}</p>
            @else
                @foreach ($httpCodes as $code => $total)
                    <div class="mb-2 flex items-center gap-3 text-xs"><span class="w-12 text-slate-400">{{ $code }}</span><div class="h-2 flex-1 rounded bg-slate-800"><div class="h-2 rounded bg-cyan-500" style="width: {{ $stats['recent_requests'] ? min(100, $total / $stats['recent_requests'] * 100) : 0 }}%"></div></div><span class="w-10 text-right text-slate-300">{{ $total }}</span></div>
                @endforeach
            @endif
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <h3 class="mb-4 text-sm font-semibold text-white">{{ __('dashboard.requests_by_route') }}</h3>
            @if ($requestsByRoute->isEmpty())
                <p class="text-sm text-slate-500">{{ __('dashboard.no_history') }}</p>
            @else
                @foreach ($requestsByRoute as $item)
                    <div class="mb-2 flex justify-between border-b border-slate-800 py-2 text-xs"><span class="text-slate-400">Route #{{ $item->route_id }}</span><span class="text-white">{{ $item->total }}</span></div>
                @endforeach
            @endif
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">{{ __('dashboard.active_routes') }}</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['routes'] }} <span class="text-sm font-normal text-slate-500">/ {{ $stats['routes_total'] }}</span></p>
            <p class="mt-1 text-xs text-slate-500">{{ __('dashboard.routes_synced') }}</p>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Upstreams &amp; Targets</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['upstreams'] }}</p>
            <p class="mt-1 text-xs text-emerald-400">
                {{ $stats['healthy_targets'] }} {{ __('dashboard.healthy') }}
                @if ($stats['unhealthy_targets'] > 0)
                    <span class="text-rose-400">/ {{ $stats['unhealthy_targets'] }} {{ __('dashboard.unhealthy') }}</span>
                @endif
            </p>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">{{ __('navigation.api_clients') }} / {{ __('navigation.api_keys') }}</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['clients'] }} <span class="text-sm font-normal text-slate-500">clients</span></p>
            <p class="mt-1 text-xs text-slate-500">{{ $stats['api_keys'] }} {{ __('dashboard.active_keys') }} (SHA-256)</p>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">{{ __('navigation.rate_limits') }}</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['rate_limits'] }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ __('dashboard.active_policies') }}</p>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">{{ __('dashboard.gateway_requests') }}</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['requests'] }}</p>
            <p class="mt-1 text-xs text-slate-500">
                {{ $stats['request_errors'] }} errors / {{ $stats['average_latency_ms'] }} ms average
            </p>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">{{ __('dashboard.open_incidents') }}</p>
            <p class="mt-2 text-2xl font-semibold text-rose-300">{{ $stats['incidents_open'] }}</p>
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">{{ __('dashboard.executed_failovers') }}</p>
            <p class="mt-2 text-2xl font-semibold text-amber-300">{{ $stats['failovers'] }}</p>
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">{{ __('dashboard.successful_failovers') }}</p>
            <p class="mt-2 text-2xl font-semibold text-emerald-300">{{ $stats['failover_successes'] }}</p>
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">{{ __('dashboard.open_circuit_breakers') }}</p>
            <p class="mt-2 text-2xl font-semibold text-rose-300">{{ $stats['circuit_breakers_open'] }}</p>
        </div>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <div class="mb-4 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-white">{{ __('dashboard.recent_incidents') }}</h3>
            <a href="{{ route('incidents.index') }}" class="text-xs font-medium text-cyan-400 hover:text-cyan-300">{{ __('dashboard.open_center') }}</a>
        </div>
        @if ($recentIncidents->isEmpty())
            <p class="text-sm text-slate-500">{{ __('dashboard.no_recent_incidents') }}</p>
        @else
            <div class="space-y-2">
                @foreach ($recentIncidents as $incident)
                    <a href="{{ route('incidents.index') }}" class="flex items-center justify-between rounded-lg border border-slate-800 px-4 py-3 hover:bg-slate-800/40">
                        <div>
                            <p class="text-xs font-medium text-slate-200">{{ $incident->title }}</p>
                            <p class="mt-1 text-[11px] text-slate-500">{{ $incident->upstream?->name ?? 'Gateway' }} · {{ $incident->opened_at?->diffForHumans() }}</p>
                        </div>
                        <span class="rounded px-2 py-1 text-[10px] {{ $incident->status === 'RESOLVED' ? 'bg-emerald-500/10 text-emerald-300' : 'bg-rose-500/10 text-rose-300' }}">{{ $incident->status }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <div class="mb-4 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-white">{{ __('dashboard.recent_audits') }}</h3>
            <a href="{{ route('audit-logs.index') }}" class="text-xs font-medium text-cyan-400 hover:text-cyan-300">
                {{ __('dashboard.view_all') }}
            </a>
        </div>

        @if ($recentAudits->isEmpty())
            <p class="text-sm text-slate-500">{{ __('dashboard.no_audits') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">{{ __('common.actions') }}</th>
                            <th class="py-2 pr-4">{{ __('common.resource') }}</th>
                            <th class="py-2 pr-4">{{ __('common.actor') }}</th>
                            <th class="py-2">{{ __('common.timestamp') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach ($recentAudits as $audit)
                            <tr>
                                <td class="py-2.5 pr-4 font-mono text-cyan-300">{{ $audit->action }}</td>
                                <td class="py-2.5 pr-4 text-slate-300">{{ $audit->resource_type }} #{{ $audit->resource_id }}</td>
                                <td class="py-2.5 pr-4 text-slate-400">{{ $audit->user?->email ?? 'system' }}</td>
                                <td class="py-2.5 text-slate-500">{{ $audit->created_at?->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
