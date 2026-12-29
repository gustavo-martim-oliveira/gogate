<div class="space-y-6">
    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-white">GoGate Control Plane</h2>
                <p class="text-sm text-slate-400">
                    Gerenciamento centralizado de rotas, upstreams, clientes, API Keys e políticas sincronizadas com o gateway Go.
                </p>
            </div>
            <span class="inline-flex w-fit items-center rounded-lg bg-cyan-500/15 px-3 py-1 text-xs font-semibold text-cyan-300 ring-1 ring-cyan-500/30">
                Fase 3 — Control Plane
            </span>
        </div>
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
                    Última verificação agora
                </p>
                @if (! empty($service['error']))<p class="mt-1 truncate text-xs text-rose-400" title="{{ $service['error'] }}">{{ $service['error'] }}</p>@endif
            </div>
        @endforeach
    </div>

    <div class="flex items-center justify-between">
        <h3 class="text-sm font-semibold text-white">Indicadores operacionais</h3>
        <select wire:model.live="period" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-300">
            <option value="15m">Últimos 15 minutos</option>
            <option value="1h">Última hora</option>
            <option value="24h">Últimas 24 horas</option>
            <option value="7d">Últimos 7 dias</option>
        </select>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">Requisições no período</p><p class="mt-2 text-2xl font-semibold text-white">{{ $stats['recent_requests'] }}</p><p class="mt-1 text-xs text-slate-500">{{ $stats['requests_per_minute'] }} por minuto</p></div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">Sucesso / Erros</p><p class="mt-2 text-2xl font-semibold text-emerald-300">{{ $stats['recent_successes'] }} <span class="text-sm text-slate-500">/ {{ $stats['recent_errors'] }}</span></p><p class="mt-1 text-xs text-rose-400">{{ $stats['error_rate'] }}% de erro</p></div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">Latência</p><p class="mt-2 text-2xl font-semibold text-white">{{ $stats['average_latency_recent_ms'] }} ms</p><p class="mt-1 text-xs text-slate-500">P95 {{ $stats['p95_latency_ms'] ?? '—' }} ms · P99 {{ $stats['p99_latency_ms'] ?? '—' }} ms</p></div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">API ativos</p><p class="mt-2 text-2xl font-semibold text-cyan-300">{{ $stats['clients'] }} clientes</p><p class="mt-1 text-xs text-slate-500">{{ $stats['api_keys'] }} API Keys</p></div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <h3 class="mb-4 text-sm font-semibold text-white">Distribuição de códigos HTTP</h3>
            @if (empty($httpCodes))
                <p class="text-sm text-slate-500">Sem histórico suficiente para este período.</p>
            @else
                @foreach ($httpCodes as $code => $total)
                    <div class="mb-2 flex items-center gap-3 text-xs"><span class="w-12 text-slate-400">{{ $code }}</span><div class="h-2 flex-1 rounded bg-slate-800"><div class="h-2 rounded bg-cyan-500" style="width: {{ $stats['recent_requests'] ? min(100, $total / $stats['recent_requests'] * 100) : 0 }}%"></div></div><span class="w-10 text-right text-slate-300">{{ $total }}</span></div>
                @endforeach
            @endif
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <h3 class="mb-4 text-sm font-semibold text-white">Requisições por rota</h3>
            @if ($requestsByRoute->isEmpty())
                <p class="text-sm text-slate-500">Sem histórico suficiente para este período.</p>
            @else
                @foreach ($requestsByRoute as $item)
                    <div class="mb-2 flex justify-between border-b border-slate-800 py-2 text-xs"><span class="text-slate-400">Route #{{ $item->route_id }}</span><span class="text-white">{{ $item->total }}</span></div>
                @endforeach
            @endif
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Active Routes</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['routes'] }} <span class="text-sm font-normal text-slate-500">/ {{ $stats['routes_total'] }}</span></p>
            <p class="mt-1 text-xs text-slate-500">Rotas sincronizadas</p>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Upstreams &amp; Targets</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['upstreams'] }}</p>
            <p class="mt-1 text-xs text-emerald-400">
                {{ $stats['healthy_targets'] }} healthy
                @if ($stats['unhealthy_targets'] > 0)
                    <span class="text-rose-400">/ {{ $stats['unhealthy_targets'] }} unhealthy</span>
                @endif
            </p>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">API Clients / Keys</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['clients'] }} <span class="text-sm font-normal text-slate-500">clients</span></p>
            <p class="mt-1 text-xs text-slate-500">{{ $stats['api_keys'] }} chaves ativas (SHA-256)</p>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Rate Limit Policies</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['rate_limits'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Políticas ativas</p>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Gateway Requests</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['requests'] }}</p>
            <p class="mt-1 text-xs text-slate-500">
                {{ $stats['request_errors'] }} errors / {{ $stats['average_latency_ms'] }} ms average
            </p>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Incidentes abertos</p>
            <p class="mt-2 text-2xl font-semibold text-rose-300">{{ $stats['incidents_open'] }}</p>
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Failovers executados</p>
            <p class="mt-2 text-2xl font-semibold text-amber-300">{{ $stats['failovers'] }}</p>
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Failovers bem-sucedidos</p>
            <p class="mt-2 text-2xl font-semibold text-emerald-300">{{ $stats['failover_successes'] }}</p>
        </div>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <div class="mb-4 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-white">Incidentes recentes</h3>
            <a href="{{ route('incidents.index') }}" class="text-xs font-medium text-cyan-400 hover:text-cyan-300">Ver central</a>
        </div>
        @if ($recentIncidents->isEmpty())
            <p class="text-sm text-slate-500">Nenhum incidente registrado.</p>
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
            <h3 class="text-sm font-semibold text-white">Recent Audit Events</h3>
            <a href="{{ route('audit-logs.index') }}" class="text-xs font-medium text-cyan-400 hover:text-cyan-300">
                View all
            </a>
        </div>

        @if ($recentAudits->isEmpty())
            <p class="text-sm text-slate-500">No administrative actions recorded yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">Action</th>
                            <th class="py-2 pr-4">Resource</th>
                            <th class="py-2 pr-4">Actor</th>
                            <th class="py-2">Timestamp</th>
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
