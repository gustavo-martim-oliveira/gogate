<div class="space-y-6">
    <div><h2 class="text-lg font-semibold text-white">Database</h2><p class="text-sm text-slate-400">Diagnóstico somente leitura do PostgreSQL utilizado pelo Control Plane.</p></div>
    @if (($metrics['error'] ?? null))
        <div class="rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 text-sm text-rose-300">{{ $metrics['error'] }}</div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach([
                'Status' => $metrics['status'], 'Driver' => $metrics['driver'], 'Banco' => $metrics['database'],
                'Versão' => $metrics['version'], 'Conexões' => $metrics['connections'],
                'Ativas' => $metrics['active_connections'], 'Ociosas' => $metrics['idle_connections'],
                'Latência' => $metrics['latency_ms'].' ms', 'Tamanho' => number_format($metrics['database_size']).' bytes'
            ] as $label => $value)
                <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">{{ $label }}</p><p class="mt-2 text-lg font-semibold text-white">{{ $value }}</p></div>
            @endforeach
        </div>
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
                <h3 class="mb-3 text-sm font-semibold text-white">Tamanho das tabelas</h3>
                @foreach ($metrics['tables'] as $table)
                    <div class="flex justify-between border-b border-slate-800 py-2 text-xs"><span class="text-slate-400">{{ $table->name }}</span><span class="text-white">{{ number_format((int) $table->bytes) }} bytes</span></div>
                @endforeach
            </div>
            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
                <h3 class="mb-3 text-sm font-semibold text-white">Registros operacionais</h3>
                @foreach ($metrics['counts'] as $table => $count)
                    <div class="flex justify-between border-b border-slate-800 py-2 text-xs"><span class="text-slate-400">{{ $table }}</span><span class="text-white">{{ number_format($count) }}</span></div>
                @endforeach
            </div>
        </div>
    @endif
    <p class="text-xs text-slate-500">Última atualização: {{ $metrics['checked_at']?->toDateTimeString() }}</p>
</div>
