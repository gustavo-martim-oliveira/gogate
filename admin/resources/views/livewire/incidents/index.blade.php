<div class="space-y-6">
    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-lg font-semibold text-white">{{ __('incidents.title') }}</h2>
                <p class="text-sm text-slate-400">{{ __('incidents.description') }}</p>
            </div>
            <span class="rounded-lg bg-rose-500/15 px-3 py-1 text-xs font-semibold text-rose-300 ring-1 ring-rose-500/30">
                {{ $incidents->total() }} {{ __('incidents.records') }}
            </span>
        </div>

        <div class="mt-5 grid gap-3 md:grid-cols-3 xl:grid-cols-6">
            <input type="search" wire:model.live.debounce.300ms="upstreamFilter" placeholder="{{ __('common.upstream') }}"
                   class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input type="search" wire:model.live.debounce.300ms="serviceFilter" placeholder="{{ __('incidents.service_api') }}"
                   class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <input type="search" wire:model.live.debounce.300ms="routeFilter" placeholder="{{ __('common.route') }}"
                   class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            <select wire:model.live="severityFilter" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <option value="">{{ __('common.severity') }}</option>
                <option value="info">Info</option>
                <option value="warning">Warning</option>
                <option value="critical">Critical</option>
            </select>
            <select wire:model.live="statusFilter" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <option value="">{{ __('common.status') }}</option>
                <option value="OPEN">OPEN</option>
                <option value="INVESTIGATING">INVESTIGATING</option>
                <option value="RESOLVED">RESOLVED</option>
            </select>
            <select wire:model.live="periodFilter" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <option value="">{{ __('common.period') }}</option>
                <option value="24h">{{ __('incidents.last_24h') }}</option>
                <option value="7d">{{ __('incidents.last_7d') }}</option>
                <option value="30d">{{ __('incidents.last_30d') }}</option>
            </select>
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-slate-800 bg-slate-900/70">
        <table class="w-full text-left text-xs">
            <thead class="border-b border-slate-800 text-slate-400">
                <tr>
                    <th class="px-4 py-3">ID</th>
                    <th class="px-4 py-3">{{ __('common.upstream') }} / {{ __('incidents.service_api') }}</th>
                    <th class="px-4 py-3">{{ __('common.route') }}</th>
                    <th class="px-4 py-3">{{ __('incidents.occurrence') }}</th>
                    <th class="px-4 py-3">{{ __('common.severity') }}</th>
                    <th class="px-4 py-3">{{ __('incidents.opened') }}</th>
                    <th class="px-4 py-3">{{ __('common.status') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/60">
                @forelse ($incidents as $incident)
                    <tr>
                        <td class="px-4 py-3 font-mono text-slate-400">#{{ $incident->id }}</td>
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-200">{{ $incident->upstream?->name ?? $incident->service_name ?? 'Gateway' }}</p>
                            <p class="mt-1 text-slate-500">{{ $incident->target?->url ?? __('incidents.destination_unknown') }}</p>
                        </td>
                        <td class="px-4 py-3 text-slate-400">{{ $incident->route_path ?? $incident->route?->path ?? '—' }}</td>
                        <td class="px-4 py-3 font-mono text-cyan-300">{{ $incident->occurrence_type }}</td>
                        <td class="px-4 py-3">
                            <span class="{{ $incident->severity === 'critical' ? 'text-rose-400' : ($incident->severity === 'warning' ? 'text-amber-300' : 'text-emerald-300') }}">
                                {{ strtoupper($incident->severity) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-slate-400">{{ $incident->opened_at?->format('Y-m-d H:i:s') }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded px-2 py-1 {{ $incident->status === 'RESOLVED' ? 'bg-emerald-500/10 text-emerald-300' : 'bg-rose-500/10 text-rose-300' }}">
                                {{ $incident->status }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <button wire:click="showDetails({{ $incident->id }})" class="text-cyan-400 hover:text-cyan-300">Detalhes</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">{{ __('incidents.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $incidents->links() }}</div>
    </div>

    @if ($selectedIncident)
        <div class="rounded-xl border border-cyan-500/20 bg-slate-900/90 p-6">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-white">Incidente #{{ $selectedIncident->id }} — {{ $selectedIncident->title }}</h3>
                    <p class="mt-1 text-xs text-slate-400">
                        {{ __('incidents.opened_at') }}: {{ $selectedIncident->opened_at?->format('Y-m-d H:i:s') }}
                        @if ($selectedIncident->resolved_at)
                            · {{ __('incidents.recovery') }}: {{ $selectedIncident->resolved_at->format('Y-m-d H:i:s') }}
                            · {{ __('incidents.duration') }}: {{ number_format($selectedIncident->duration_ms / 1000, 2) }}s
                        @endif
                    </p>
                </div>
                <button wire:click="closeDetails" class="text-slate-400 hover:text-white">{{ __('common.close') }}</button>
            </div>

            @can('incidents.manage')
            <div class="mt-5 flex gap-2">
                @if ($selectedIncident->status !== 'INVESTIGATING')
                    <button wire:click="investigate({{ $selectedIncident->id }})" class="rounded border border-amber-500/30 px-3 py-1.5 text-xs text-amber-300">{{ __('incidents.investigate') }}</button>
                @endif
                @if ($selectedIncident->status !== 'RESOLVED')
                    <button wire:click="resolve({{ $selectedIncident->id }})" class="rounded border border-emerald-500/30 px-3 py-1.5 text-xs text-emerald-300">{{ __('incidents.resolve') }}</button>
                @endif
            </div>
            @endcan

            <div class="mt-5 space-y-2">
                @foreach ($selectedIncident->events as $event)
                    <div class="rounded-lg border border-slate-800 bg-slate-950/70 p-3 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-mono text-cyan-300">{{ $event->event_type }}</span>
                            <span class="text-slate-500">{{ $event->occurred_at?->format('Y-m-d H:i:s') }}</span>
                        </div>
                        @if ($event->request_id)<p class="mt-2 text-slate-400">Request ID: <span class="font-mono text-slate-300">{{ $event->request_id }}</span></p>@endif
                        @if ($event->alternate_target_url)<p class="mt-1 text-slate-400">{{ __('incidents.alternative_destination') }}: {{ $event->alternate_target_url }}</p>@endif
                        @if ($event->attempts)<p class="mt-1 text-slate-400">{{ __('common.attempts') }}: {{ $event->attempts }}</p>@endif
                        @if ($event->error)<p class="mt-1 text-rose-300">{{ $event->error }}</p>@endif
                        @if ($event->result)<p class="mt-1 text-emerald-300">{{ __('common.result') }}: {{ $event->result }}</p>@endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
