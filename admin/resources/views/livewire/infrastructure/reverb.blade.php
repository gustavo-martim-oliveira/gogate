<div class="space-y-6">
    <div><h2 class="text-lg font-semibold text-white">{{ __('infrastructure.reverb_title') }}</h2><p class="text-sm text-slate-400">{{ __('infrastructure.reverb_description') }}</p></div>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([
            __('infrastructure.state') => $metrics['state'], __('common.status') => $metrics['status'], __('infrastructure.endpoint') => ($metrics['host'] ?? '—').':'.($metrics['port'] ?? '—'),
            __('common.latency') => isset($metrics['latency_ms']) ? $metrics['latency_ms'].' ms' : __('common.unhealthy'),
            __('infrastructure.published_events') => $metrics['published_events'] ?? 0, __('infrastructure.failures') => $metrics['publication_failures'] ?? 0,
        ] as $label => $value)
            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5"><p class="text-xs uppercase text-slate-500">{{ $label }}</p><p class="mt-2 text-xl font-semibold text-white">{{ $value }}</p></div>
        @endforeach
    </div>
    @if (($metrics['error'] ?? null))
        <div class="rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 text-sm text-rose-300">{{ $metrics['error'] }}</div>
    @else
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-5 text-sm text-slate-400">
            {{ __('infrastructure.last_event') }}: {{ $metrics['last_event_at'] ? \Carbon\Carbon::parse($metrics['last_event_at'])->diffForHumans() : __('infrastructure.no_event') }}
        </div>
    @endif
    <p class="text-xs text-slate-500">{{ __('infrastructure.last_test') }}: {{ $metrics['checked_at']?->toDateTimeString() }}</p>
</div>
