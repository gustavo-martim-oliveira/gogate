<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-lg font-semibold text-white">Gateway Request Logs</h2>
            <p class="text-sm text-slate-400">Registros reais armazenados no histórico do Gateway.</p>
        </div>
        <select wire:model.live="period" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <option value="15m">Últimos 15 minutos</option>
            <option value="1h">Última hora</option>
            <option value="24h">Últimas 24 horas</option>
            <option value="7d">Últimos 7 dias</option>
        </select>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
        @foreach([
            'Total' => $metrics['total'],
            'Sucesso' => $metrics['successes'],
            'Erros' => $metrics['errors'],
            'Taxa de erro' => $metrics['error_rate'].'%',
            'Latência média' => $metrics['average_latency_ms'].' ms',
            'Failovers' => $metrics['failovers'],
        ] as $label => $value)
            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-4">
                <p class="text-xs uppercase text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-xl font-semibold text-white">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5 lg:col-span-2">
            <h3 class="mb-3 text-sm font-semibold text-white">Requisições por intervalo</h3>
            @if (empty($timeSeries))
                <p class="text-sm text-slate-500">Nenhum registro no período selecionado.</p>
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
            <h3 class="mb-3 text-sm font-semibold text-white">Códigos HTTP</h3>
            @forelse ($httpCodes as $item)
                <div class="mb-2 flex justify-between text-xs"><span class="text-slate-400">{{ $item['code'] }}</span><span class="text-white">{{ $item['total'] }}</span></div>
            @empty
                <p class="text-sm text-slate-500">Sem dados.</p>
            @endforelse
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <h3 class="mb-3 text-sm font-semibold text-white">Métodos HTTP</h3>
            @forelse ($methods as $item)
                <div class="mb-2 flex justify-between text-xs"><span class="text-slate-400">{{ $item['method'] }}</span><span class="text-white">{{ $item['total'] }}</span></div>
            @empty
                <p class="text-sm text-slate-500">Sem dados.</p>
            @endforelse
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5 lg:col-span-2">
            <h3 class="mb-3 text-sm font-semibold text-white">Requisições por Upstream</h3>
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
                <option value="">Todos os métodos</option>
                @foreach(['GET','POST','PUT','PATCH','DELETE','HEAD','OPTIONS','TRACE'] as $method)
                    <option value="{{ $method }}">{{ $method }}</option>
                @endforeach
            </select>
            <input wire:model.live="status" type="number" min="100" max="599" placeholder="Status HTTP" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live.debounce.300ms="routeFilter" placeholder="Rota" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live.debounce.300ms="upstreamFilter" placeholder="Upstream" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live.debounce.300ms="targetFilter" placeholder="Target (failover)" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live.debounce.300ms="apiClientFilter" placeholder="API Client" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live="dateFrom" type="datetime-local" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input wire:model.live="dateTo" type="datetime-local" class="rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <label class="flex items-center gap-2 text-xs text-slate-300"><input type="checkbox" wire:model.live="onlyErrors" class="rounded border-slate-600"> Somente erros</label>
            <label class="flex items-center gap-2 text-xs text-slate-300"><input type="checkbox" wire:model.live="onlyFailover" class="rounded border-slate-600"> Somente failover</label>
            <button type="button" wire:click="clearFilters" class="rounded-lg border border-slate-700 px-3 py-2 text-xs text-slate-300 hover:bg-slate-800">Limpar filtros</button>
        </div>

        @if ($logs->isEmpty())
            <p class="py-8 text-center text-sm text-slate-500">Nenhuma requisição encontrada para os filtros selecionados.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">Timestamp</th>
                            <th class="py-2 pr-4">Request ID</th>
                            <th class="py-2 pr-4">Método</th>
                            <th class="py-2 pr-4">Caminho</th>
                            <th class="py-2 pr-4">Rota</th>
                            <th class="py-2 pr-4">Upstream</th>
                            <th class="py-2 pr-4">Target</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2 pr-4">Latência</th>
                            <th class="py-2 pr-4">Tentativas</th>
                            <th class="py-2 pr-4">API Client</th>
                            <th class="py-2">Failover</th>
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
                                <td class="py-3">{{ $failover ? 'Sim' : 'Não' }}</td>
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
                    <div><h3 class="text-sm font-semibold text-white">Detalhes da requisição</h3><p class="mt-1 font-mono text-xs text-cyan-300">{{ $selectedLog->request_id }}</p></div>
                    <button type="button" wire:click="closeDetails" class="text-sm text-slate-400">Fechar</button>
                </div>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <div><dt class="text-xs text-slate-500">Método</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->method }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Timestamp</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->created_at?->toDateTimeString() }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Caminho</dt><dd class="mt-1 break-all text-sm text-white">{{ $selectedLog->path }}</dd></div>
                    <div><dt class="text-xs text-slate-500">IP de origem</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->ip_address ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Rota</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->route?->name ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Upstream</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->upstream?->name ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Target</dt><dd class="mt-1 break-all font-mono text-sm text-white">{{ $selectedLog->target_url ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Código HTTP</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->response_status }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Latência</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->response_time_ms }} ms</dd></div>
                    <div><dt class="text-xs text-slate-500">Tentativas</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->attempts }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Failover</dt><dd class="mt-1 text-sm {{ $selectedLog->failover_executed ? 'text-amber-300' : 'text-slate-300' }}">{{ $selectedLog->failover_executed ? 'Sim' : 'Não' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">API Client</dt><dd class="mt-1 text-sm text-white">{{ $selectedLog->client?->name ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Resultado</dt><dd class="mt-1 text-sm {{ $selectedLog->response_status >= 400 ? 'text-rose-300' : 'text-emerald-300' }}">{{ $selectedLog->response_status >= 400 ? 'Erro' : 'Sucesso' }}</dd></div>
                    @if ($selectedLog->error)
                        <div class="sm:col-span-2"><dt class="text-xs text-slate-500">Erro</dt><dd class="mt-1 break-all text-sm text-rose-300">{{ $this->maskedValue($selectedLog->error) }}</dd></div>
                    @endif
                </dl>
                @if ($selectedLog->failoverEvents->isNotEmpty())
                    <div class="mt-6">
                        <h4 class="mb-3 text-xs font-semibold uppercase text-slate-400">Histórico de failover</h4>
                        <div class="space-y-2">
                            @foreach ($selectedLog->failoverEvents as $event)
                                <div class="rounded-lg border border-slate-800 p-3 text-xs">
                                    <div class="flex justify-between"><span class="text-slate-300">{{ $event->alternate_target_url ?? 'Target alternativo não informado' }}</span><span class="text-slate-500">{{ $event->occurred_at?->toDateTimeString() }}</span></div>
                                    <div class="mt-2 text-slate-400">Tentativas: {{ $event->attempts }} · Resultado: {{ $event->result ?? '—' }}</div>
                                    @if ($event->error)
                                        <div class="mt-2 break-all text-rose-300">Erro: {{ $this->maskedValue($event->error) }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @else
                    <p class="mt-6 text-xs text-slate-500">Nenhum evento de failover associado a esta requisição.</p>
                @endif
            </div>
        </div>
    @endif
</div>
