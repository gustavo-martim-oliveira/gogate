<div class="space-y-6">
    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-sm font-semibold text-white">{{ __('audit_logs.title') }}</h2>

            <div class="flex flex-wrap gap-3">
                <select wire:model.live="resourceFilter"
                        class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-white focus:border-cyan-500 focus:outline-none">
                    <option value="">{{ __('audit_logs.all_resources') }}</option>
                    @foreach ($resourceTypes as $type)
                        <option value="{{ $type }}">{{ $type }}</option>
                    @endforeach
                </select>

                <input type="search" wire:model.live.debounce.300ms="actionSearch" placeholder="{{ __('audit_logs.filter_action') }}"
                       class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
            </div>
        </div>

        @if ($logs->isEmpty())
            <p class="text-sm text-slate-500">{{ __('audit_logs.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">{{ __('common.timestamp') }}</th>
                            <th class="py-2 pr-4">{{ __('common.actions') }}</th>
                            <th class="py-2 pr-4">{{ __('common.resource') }}</th>
                            <th class="py-2 pr-4">{{ __('common.actor') }}</th>
                            <th class="py-2">{{ __('common.metadata') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach ($logs as $log)
                            <tr>
                                <td class="py-3 pr-4 text-slate-400">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td class="py-3 pr-4 font-mono text-cyan-300">{{ $log->action }}</td>
                                <td class="py-3 pr-4 text-slate-200">{{ $log->resource_type }} #{{ $log->resource_id }}</td>
                                <td class="py-3 pr-4 text-slate-400">{{ $log->user?->email ?? __('audit_logs.system') }}</td>
                                <td class="py-3 font-mono text-[11px] text-slate-400">{{ json_encode($log->metadata ?? []) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</div>
