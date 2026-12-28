<div class="space-y-6">
    @if ($generatedPlainKey)
        <div class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-5">
            <div class="flex items-start justify-between gap-4">
                <div class="space-y-2">
                    <h3 class="text-sm font-semibold text-amber-300">Store this API Key securely now</h3>
                    <p class="text-xs text-amber-200/80">
                        Only the SHA-256 hash is persisted in PostgreSQL. You will not be able to retrieve the plaintext key again.
                    </p>
                    <code class="block rounded-lg border border-amber-500/30 bg-slate-950 px-3 py-2 font-mono text-sm text-white select-all">
                        {{ $generatedPlainKey }}
                    </code>
                </div>
                <button type="button" wire:click="dismissPlainKey" class="text-xs text-amber-300 hover:text-white">
                    Dismiss
                </button>
            </div>
        </div>
    @endif

    @if ($feedbackMessage && ! $generatedPlainKey)
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            {{ $feedbackMessage }}
        </div>
    @endif

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <h2 class="mb-4 text-sm font-semibold text-white">Issue New API Key</h2>

        <form wire:submit="createKey" class="grid gap-4 sm:grid-cols-4">
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-300">Client</label>
                <select wire:model="apiClientId"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                    <option value="">Select client...</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->id }}">{{ $client->name }}</option>
                    @endforeach
                </select>
                @error('apiClientId') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-slate-300">Key Label</label>
                <input type="text" wire:model="name" placeholder="production-v1"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
                @error('name') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-slate-300">Expires At (optional)</label>
                <input type="datetime-local" wire:model="expiresAt"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                @error('expiresAt') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-end">
                <button type="submit"
                        class="w-full rounded-lg bg-cyan-500 px-4 py-2 text-xs font-semibold text-slate-950 transition hover:bg-cyan-400">
                    Generate Key
                </button>
            </div>
        </form>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-6">
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-sm font-semibold text-white">Issued API Keys</h2>
            <select wire:model.live="filterClientId"
                    class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-white focus:border-cyan-500 focus:outline-none">
                <option value="">All clients</option>
                @foreach ($clients as $client)
                    <option value="{{ $client->id }}">{{ $client->name }}</option>
                @endforeach
            </select>
        </div>

        @if ($apiKeys->isEmpty())
            <p class="text-sm text-slate-500">No API keys issued yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-800 text-slate-400">
                        <tr>
                            <th class="py-2 pr-4">Label</th>
                            <th class="py-2 pr-4">Client</th>
                            <th class="py-2 pr-4">Hash Fingerprint</th>
                            <th class="py-2 pr-4">Expires</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach ($apiKeys as $apiKey)
                            <tr>
                                <td class="py-3 pr-4 font-medium text-white">{{ $apiKey->name }}</td>
                                <td class="py-3 pr-4 text-slate-300">{{ $apiKey->client?->name ?? '—' }}</td>
                                <td class="py-3 pr-4 font-mono text-slate-500">{{ substr($apiKey->key_hash, 0, 12) }}...</td>
                                <td class="py-3 pr-4 text-slate-400">{{ $apiKey->expires_at?->format('Y-m-d H:i') ?? 'Never' }}</td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $apiKey->is_active && ! $apiKey->isExpired() ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $apiKey->isExpired() ? 'Expired' : ($apiKey->is_active ? 'Active' : 'Revoked') }}
                                    </span>
                                </td>
                                <td class="py-3 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <button wire:click="toggleActive({{ $apiKey->id }})" class="text-slate-400 hover:text-white">
                                            {{ $apiKey->is_active ? 'Revoke' : 'Activate' }}
                                        </button>
                                        @if ($confirmingDeleteId === $apiKey->id)
                                            <button wire:click="delete({{ $apiKey->id }})" class="rounded bg-rose-600 px-2 py-0.5 font-semibold text-white">
                                                Confirm
                                            </button>
                                        @else
                                            <button wire:click="confirmDelete({{ $apiKey->id }})" class="text-rose-400 hover:text-rose-300">
                                                Delete
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $apiKeys->links() }}
            </div>
        @endif
    </div>
</div>
