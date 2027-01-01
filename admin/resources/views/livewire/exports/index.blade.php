<div wire:poll.5s class="space-y-6">
    <div>
        <h2 class="text-lg font-semibold text-white">{{ __('exports.title') }}</h2>
        <p class="text-sm text-slate-400">{{ __('exports.description') }}</p>
    </div>

    @if ($feedbackMessage)
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">{{ $feedbackMessage }}</div>
    @endif

    <form wire:submit="createExport" class="rounded-xl border border-slate-800 bg-slate-900/70 p-6 space-y-4">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('exports.dataset') }}</label>
                <select wire:model.live="exportType" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                    @foreach ($allowedTypes as $type)
                        <option value="{{ $type }}">{{ __('exports.types.'.$type) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-300">{{ __('exports.format') }}</label>
                <select wire:model="format" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                    <option value="csv">CSV</option>
                    <option value="json">JSON</option>
                </select>
            </div>
        </div>

        @if ($exportType === 'request_logs')
            <div class="grid gap-3 md:grid-cols-4">
                <input type="datetime-local" wire:model="reqDateFrom" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="datetime-local" wire:model="reqDateTo" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="text" wire:model="reqMethod" placeholder="{{ __('common.methods') }}" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="number" wire:model="reqStatus" placeholder="HTTP Status" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="text" wire:model="reqRoute" placeholder="{{ __('common.route') }}" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="text" wire:model="reqUpstream" placeholder="{{ __('common.upstream') }}" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="text" wire:model="reqTarget" placeholder="{{ __('common.target') }}" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="text" wire:model="reqApiClient" placeholder="API Client" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            </div>
            <label class="flex items-center gap-2 text-xs text-slate-300">
                <input type="checkbox" wire:model="reqOnlyErrors" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                <span>{{ __('exports.only_errors') }}</span>
            </label>
        @elseif ($exportType === 'audit_logs')
            <div class="grid gap-3 md:grid-cols-3">
                <input type="datetime-local" wire:model="auditDateFrom" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="datetime-local" wire:model="auditDateTo" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="text" wire:model="auditUser" placeholder="{{ __('users.user') }}" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="text" wire:model="auditAction" placeholder="{{ __('audit_logs.action') }}" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="text" wire:model="auditResourceType" placeholder="{{ __('audit_logs.resource') }}" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
            </div>
        @else
            <div class="grid gap-3 md:grid-cols-4">
                <input type="text" wire:model="routeSearch" placeholder="{{ __('routes.search') }}" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <input type="text" wire:model="routeMethod" placeholder="{{ __('common.methods') }}" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                <select wire:model="routeUpstreamId" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                    <option value="">{{ __('dashboard.all_upstreams') }}</option>
                    @foreach ($upstreams as $upstream)
                        <option value="{{ $upstream->id }}">{{ $upstream->name }}</option>
                    @endforeach
                </select>
                <select wire:model="routeIsActive" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white">
                    <option value="">{{ __('common.status') }}</option>
                    <option value="1">{{ __('common.active') }}</option>
                    <option value="0">{{ __('common.inactive') }}</option>
                </select>
            </div>
        @endif

        <button type="submit" class="rounded-lg bg-cyan-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-cyan-400">
            {{ __('exports.generate') }}
        </button>
    </form>

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <h3 class="mb-4 text-sm font-semibold text-white">{{ __('exports.history') }}</h3>
        @if ($exports->isEmpty())
            <p class="text-sm text-slate-500">{{ __('exports.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">{{ __('exports.dataset') }}</th>
                            <th class="py-2 pr-4">{{ __('exports.format') }}</th>
                            <th class="py-2 pr-4">{{ __('exports.rows') }}</th>
                            <th class="py-2 pr-4">{{ __('common.status') }}</th>
                            <th class="py-2 pr-4">{{ __('backups.created_at') }}</th>
                            <th class="py-2 text-right">{{ __('common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach ($exports as $export)
                            <tr>
                                <td class="py-3 pr-4 text-slate-200">{{ __('exports.types.'.$export->export_type) }}</td>
                                <td class="py-3 pr-4 uppercase font-mono text-cyan-300">{{ $export->format }}</td>
                                <td class="py-3 pr-4 text-slate-400">{{ $export->row_count ?? '—' }}</td>
                                <td class="py-3 pr-4">
                                    <span class="rounded px-2 py-0.5 text-[11px] {{ $export->status === 'completed' ? 'bg-emerald-500/15 text-emerald-300' : ($export->status === 'failed' ? 'bg-rose-500/15 text-rose-300' : 'bg-amber-500/15 text-amber-300') }}">
                                        {{ __('backups.status.'.$export->status) }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4 text-slate-500">{{ $export->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td class="py-3 text-right">
                                    @if ($export->status === 'completed')
                                        <a href="{{ route('exports.download', $export) }}" class="text-cyan-300 hover:text-cyan-200">{{ __('backups.download') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $exports->links() }}</div>
        @endif
    </div>
</div>
