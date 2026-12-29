<div class="space-y-6">
    <div><h2 class="text-lg font-semibold text-white">{{ __('infrastructure.database_title') }}</h2><p class="text-sm text-slate-400">{{ __('infrastructure.database_description') }}</p></div>
    @if (($metrics['error'] ?? null))
        <div class="rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 text-sm text-rose-300">{{ $metrics['error'] }}</div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach([
                __('common.status') => $metrics['status'], __('infrastructure.driver') => $metrics['driver'], __('infrastructure.database') => $metrics['database'],
                __('infrastructure.version') => $metrics['version'], __('infrastructure.connections') => $metrics['connections'],
                __('infrastructure.active_connections') => $metrics['active_connections'], __('infrastructure.idle_connections') => $metrics['idle_connections'],
                __('common.latency') => $metrics['latency_ms'].' ms', __('infrastructure.size') => number_format($metrics['database_size']).' bytes'
            ] as $label => $value)
                <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">{{ $label }}</p><p class="mt-2 text-lg font-semibold text-white">{{ $value }}</p></div>
            @endforeach
        </div>
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
                <h3 class="mb-3 text-sm font-semibold text-white">{{ __('infrastructure.table_sizes') }}</h3>
                @foreach ($metrics['tables'] as $table)
                    <div class="flex justify-between border-b border-slate-800 py-2 text-xs"><span class="text-slate-400">{{ $table->name }}</span><span class="text-white">{{ number_format((int) $table->bytes) }} bytes</span></div>
                @endforeach
            </div>
            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5">
                <h3 class="mb-3 text-sm font-semibold text-white">{{ __('infrastructure.operational_records') }}</h3>
                @foreach ($metrics['counts'] as $table => $count)
                    <div class="flex justify-between border-b border-slate-800 py-2 text-xs"><span class="text-slate-400">{{ $table }}</span><span class="text-white">{{ number_format($count) }}</span></div>
                @endforeach
            </div>
        </div>
    @endif
    <p class="text-xs text-slate-500">{{ __('common.last_update') }}: {{ $metrics['checked_at']?->toDateTimeString() }}</p>
</div>
