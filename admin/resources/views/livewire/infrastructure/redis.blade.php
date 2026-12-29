<div class="space-y-6">
    <div><h2 class="text-lg font-semibold text-white">Redis</h2><p class="text-sm text-slate-400">Diagnóstico somente leitura da conexão utilizada pelo GoGate.</p></div>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([
            'Status' => $metrics['status'] ?? 'UNKNOWN',
            'Endpoint' => ($metrics['host'] ?? '—').':'.($metrics['port'] ?? '—'),
            'Versão' => $metrics['version'] ?? '—',
            'Uptime' => isset($metrics['uptime_seconds']) ? number_format($metrics['uptime_seconds']).' s' : '—',
            'Memória usada' => isset($metrics['used_memory']) ? number_format($metrics['used_memory']).' bytes' : '—',
            'Limite de memória' => isset($metrics['max_memory']) ? ($metrics['max_memory'] ? number_format($metrics['max_memory']).' bytes' : 'Sem limite') : '—',
            'Clientes' => $metrics['connected_clients'] ?? '—',
            'Ops/s' => $metrics['operations_per_second'] ?? '—',
        ] as $label => $value)
            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">{{ $label }}</p><p class="mt-2 text-xl font-semibold text-white">{{ $value }}</p></div>
        @endforeach
    </div>
    @if (($metrics['error'] ?? null))
        <div class="rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 text-sm text-rose-300">{{ $metrics['error'] }}</div>
    @endif
    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <h3 class="mb-3 text-sm font-semibold text-white">Cache</h3>
            <p class="text-sm text-slate-400">Hit rate: {{ data_get($metrics, 'hit_rate') !== null ? data_get($metrics, 'hit_rate').'%' : 'Indisponível' }}</p>
            <p class="text-sm text-slate-400">Miss rate: {{ data_get($metrics, 'miss_rate') !== null ? data_get($metrics, 'miss_rate').'%' : 'Indisponível' }}</p>
            <p class="text-sm text-slate-400">Comandos processados: {{ number_format($metrics['commands_processed'] ?? 0) }}</p>
        </div>
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
            <h3 class="mb-3 text-sm font-semibold text-white">Filas Redis do projeto</h3>
            @foreach ($metrics['streams'] ?? [] as $key => $length)
                <div class="flex justify-between border-b border-slate-800 py-2 text-xs"><span class="text-slate-400">{{ $key }}</span><span class="text-white">{{ $length }}</span></div>
            @endforeach
        </div>
    </div>
    <p class="text-xs text-slate-500">Última atualização: {{ $metrics['checked_at']?->toDateTimeString() }}</p>
</div>
