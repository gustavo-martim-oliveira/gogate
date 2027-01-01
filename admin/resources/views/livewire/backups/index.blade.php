<div wire:poll.5s class="space-y-6">
    <div>
        <h2 class="text-lg font-semibold text-white">{{ __('backups.title') }}</h2>
        <p class="text-sm text-slate-400">{{ __('backups.description') }}</p>
    </div>

    @if ($feedbackMessage)
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">{{ $feedbackMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">{{ $errorMessage }}</div>
    @endif

    @can('backups.create')
        <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6 space-y-4">
            <h3 class="text-sm font-semibold text-white">{{ __('backups.new_backup') }}</h3>
            <div class="flex flex-wrap gap-6 text-xs text-slate-300">
                <label class="flex items-center gap-2">
                    <input type="checkbox" wire:model="includeRequestLogs" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>{{ __('backups.include_request_logs') }}</span>
                </label>
                <label class="flex items-center gap-2">
                    <input type="checkbox" wire:model="includeAuditLogs" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                    <span>{{ __('backups.include_audit_logs') }}</span>
                </label>
            </div>
            <p class="text-xs text-slate-500">{{ __('backups.schema_hint') }}</p>
            <button type="button" wire:click="createBackup" class="rounded-lg bg-cyan-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-cyan-400">
                {{ __('backups.generate') }}
            </button>
        </div>
    @endcan

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <h3 class="mb-4 text-sm font-semibold text-white">{{ __('backups.history') }}</h3>
        @if ($backups->isEmpty())
            <p class="text-sm text-slate-500">{{ __('backups.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">{{ __('backups.file') }}</th>
                            <th class="py-2 pr-4">{{ __('backups.mode') }}</th>
                            <th class="py-2 pr-4">{{ __('common.status') }}</th>
                            <th class="py-2 pr-4">{{ __('backups.size') }}</th>
                            <th class="py-2 pr-4">{{ __('backups.created_at') }}</th>
                            <th class="py-2 text-right">{{ __('common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach ($backups as $backup)
                            <tr>
                                <td class="py-3 pr-4 font-mono text-slate-200">{{ $backup->filename }}</td>
                                <td class="py-3 pr-4 text-slate-400">{{ __('backups.modes.'.$backup->modeLabel()) }}</td>
                                <td class="py-3 pr-4">
                                    <span class="rounded px-2 py-0.5 text-[11px] {{ $backup->status === 'completed' ? 'bg-emerald-500/15 text-emerald-300' : ($backup->status === 'failed' ? 'bg-rose-500/15 text-rose-300' : 'bg-amber-500/15 text-amber-300') }}">
                                        {{ __('backups.status.'.$backup->status) }}
                                    </span>
                                    @if ($backup->error_message)
                                        <p class="mt-1 max-w-64 truncate text-[11px] text-rose-300" title="{{ $backup->error_message }}">{{ $backup->error_message }}</p>
                                    @endif
                                </td>
                                <td class="py-3 pr-4 text-slate-400">
                                    {{ $backup->size_bytes !== null ? number_format($backup->size_bytes / 1024, 1).' KB' : '—' }}
                                </td>
                                <td class="py-3 pr-4 text-slate-500">{{ $backup->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td class="py-3 text-right">
                                    <div class="inline-flex items-center gap-3">
                                        @can('backups.download')
                                            @if ($backup->status === 'completed')
                                                <a href="{{ route('backups.download', $backup) }}" class="text-cyan-300 hover:text-cyan-200">{{ __('backups.download') }}</a>
                                            @endif
                                        @endcan
                                        @can('backups.delete')
                                            @if ($confirmingDeleteId === $backup->id)
                                                <button wire:click="deleteBackup({{ $backup->id }})" class="rounded bg-rose-600 px-2 py-0.5 font-semibold text-white">{{ __('common.confirm') }}</button>
                                            @else
                                                <button wire:click="confirmDelete({{ $backup->id }})" class="text-rose-400 hover:text-rose-300">{{ __('common.delete') }}</button>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $backups->links() }}</div>
        @endif
    </div>
</div>
