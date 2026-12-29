<div class="space-y-6">
    <div><h2 class="text-lg font-semibold text-white">Laravel Reverb</h2><p class="text-sm text-slate-400">Verificação real de conectividade TCP e contadores de publicação disponíveis.</p></div>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([
            'Estado' => $metrics['state'], 'Status' => $metrics['status'], 'Endpoint' => ($metrics['host'] ?? '—').':'.($metrics['port'] ?? '—'),
            'Latência' => isset($metrics['latency_ms']) ? $metrics['latency_ms'].' ms' : 'Indisponível',
            'Eventos publicados' => $metrics['published_events'] ?? 0, 'Falhas' => $metrics['publication_failures'] ?? 0,
        ] as $label => $value)
            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">{{ $label }}</p><p class="mt-2 text-xl font-semibold text-white">{{ $value }}</p></div>
        @endforeach
    </div>
    @if (($metrics['error'] ?? null))
        <div class="rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 text-sm text-rose-300">{{ $metrics['error'] }}</div>
    @else
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5 text-sm text-slate-400">
            Último evento: {{ $metrics['last_event_at'] ? \Carbon\Carbon::parse($metrics['last_event_at'])->diffForHumans() : 'Nenhum evento registrado' }}
        </div>
    @endif
    <p class="text-xs text-slate-500">Último teste: {{ $metrics['checked_at']?->toDateTimeString() }}</p>
</div>
