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
