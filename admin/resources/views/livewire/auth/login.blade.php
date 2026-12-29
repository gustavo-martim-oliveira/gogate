<div class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900/90 p-8 shadow-2xl">
    <div class="mb-6 flex items-center gap-3">
        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-cyan-500/15 text-sm font-bold text-cyan-400 ring-1 ring-cyan-500/30">
            GG
        </span>
        <div>
            <h1 class="text-lg font-semibold text-white">{{ __('authentication.title') }}</h1>
            <p class="text-xs text-slate-400">{{ __('authentication.subtitle') }}</p>
        </div>
    </div>

    <form wire:submit="authenticate" class="space-y-4">
        <div>
            <label for="email" class="mb-1.5 block text-xs font-medium text-slate-300">{{ __('authentication.email') }}</label>
            <input id="email"
                   type="email"
                   wire:model="email"
                   autocomplete="email"
                   required
                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
            @error('email')
                <p class="mt-1 text-xs text-rose-400">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="mb-1.5 block text-xs font-medium text-slate-300">{{ __('authentication.password') }}</label>
            <input id="password"
                   type="password"
                   wire:model="password"
                   autocomplete="current-password"
                   required
                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
            @error('password')
                <p class="mt-1 text-xs text-rose-400">{{ $message }}</p>
            @enderror
        </div>

        <label class="flex items-center gap-2 text-xs text-slate-400">
            <input type="checkbox" wire:model="remember" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
            <span>{{ __('authentication.remember') }}</span>
        </label>

        <button type="submit"
                class="w-full rounded-lg bg-cyan-500 px-4 py-2.5 text-sm font-semibold text-slate-950 transition hover:bg-cyan-400">
            {{ __('authentication.sign_in') }}
        </button>
    </form>
</div>
