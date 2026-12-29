<div class="w-full">
    <div class="mb-6 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#6D4AFF]/20 text-lg font-bold text-[#A99AFF] ring-1 ring-[#6D4AFF]/40">GG</span>
            <div>
                <p class="text-lg font-semibold">{{ __('common.app_name') }}</p>
                <p class="text-xs text-slate-400">{{ __('installer.assistant') }}</p>
            </div>
        </div>
        <span class="text-xs text-slate-500">{{ __('installer.step', ['current' => $step, 'total' => 8]) }}</span>
    </div>

    <div class="mb-6 h-1.5 overflow-hidden rounded-full bg-slate-800">
        <div class="h-full rounded-full bg-[#6D4AFF] transition-all" style="width: {{ $step / 8 * 100 }}%"></div>
    </div>

    @if ($feedbackMessage)
        <div class="mb-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-sm text-emerald-300">{{ $feedbackMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="mb-4 rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 text-sm text-rose-300">{{ $errorMessage }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[240px_1fr]">
        <aside class="rounded-2xl border border-slate-800 bg-[#161C2D] p-4">
            @foreach([
                1 => __('installer.steps.language'),
                2 => __('installer.steps.requirements'),
                3 => __('installer.steps.database'),
                4 => __('installer.steps.administrator'),
                5 => __('installer.steps.services'),
                6 => __('installer.steps.migrations'),
                7 => __('installer.steps.initial_data'),
                8 => __('installer.steps.completion'),
            ] as $number => $label)
                <div class="mb-2 flex items-center gap-3 rounded-lg px-3 py-2 {{ $step === $number ? 'bg-[#6D4AFF]/15 text-white' : 'text-slate-400' }}">
                    <span class="flex h-7 w-7 items-center justify-center rounded-full text-xs {{ in_array((string) $number, $completed) ? 'bg-[#15D0A5] text-slate-950' : ($step === $number ? 'bg-[#6D4AFF] text-white' : 'bg-slate-800 text-slate-400') }}">
                        {{ in_array((string) $number, $completed) ? '✓' : $number }}
                    </span>
                    <span class="text-sm">{{ $label }}</span>
                </div>
            @endforeach
        </aside>

        <section class="rounded-2xl border border-slate-800 bg-[#161C2D] p-6">
            @if ($step === 1)
                <h2 class="text-xl font-semibold">{{ __('installer.welcome_title') }}</h2>
                <p class="mt-1 text-sm text-slate-400">{{ __('installer.welcome_description') }}</p>
                <div class="mt-6">
                    <label class="mb-2 block text-xs font-medium text-slate-300">{{ __('installer.language_label') }}</label>
                    <select wire:model.live="locale" wire:change="selectLocale" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-3 text-sm text-white">
                        <option value="pt_BR">🇧🇷 Português (Brasil)</option>
                        <option value="en">🇺🇸 English</option>
                        <option value="ru">🇷🇺 Русский</option>
                    </select>
                    <p class="mt-2 text-xs text-slate-500">{{ __('installer.language_hint') }}</p>
                </div>
                <div class="mt-6 flex justify-end">
                    <button type="button" wire:click="continueFromLanguage" class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold text-white">
                        {{ __('common.continue') }}
                    </button>
                </div>
            @elseif ($step === 2)
                <h2 class="text-xl font-semibold">{{ __('installer.requirements_title') }}</h2>
                <p class="mt-1 text-sm text-slate-400">{{ __('installer.requirements_description') }}</p>
                <div class="mt-6 space-y-3">
                    @foreach ($requirements as $key => $requirement)
                        <div class="flex items-center justify-between rounded-xl border border-slate-800 bg-slate-950/40 p-4">
                            <div>
                                <p class="text-sm text-slate-200">{{ str_replace('_', ' ', ucfirst($key)) }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $requirement['message'] }}</p>
                            </div>
                            <span class="rounded-full px-3 py-1 text-xs {{ $requirement['ok'] ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300' }}">
                                {{ $requirement['ok'] ? 'OK' : __('common.required') }}
                            </span>
                        </div>
                    @endforeach
                </div>
                <div class="mt-6 flex justify-end">
                    <button type="button" wire:click="refreshRequirements" class="mr-3 rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">{{ __('common.refresh') }}</button>
                    <button type="button"
                            wire:click="continueFromRequirements"
                            @disabled(collect($requirements)->contains(fn ($item) => $item['required'] && ! $item['ok']))
                            class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-40">
                        {{ __('common.continue') }}
                    </button>
                </div>
            @elseif ($step === 3)
                <h2 class="text-xl font-semibold">{{ __('installer.database_title') }}</h2>
                <p class="mt-1 text-sm text-slate-400">{{ __('installer.database_description') }}</p>
                <form wire:submit="continueFromDatabase" class="mt-6 grid gap-4 sm:grid-cols-2">
                    <div><label class="mb-1 block text-xs text-slate-400">{{ __('installer.host') }}</label><input wire:model="dbHost" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm"></div>
                    <div><label class="mb-1 block text-xs text-slate-400">{{ __('installer.port') }}</label><input wire:model="dbPort" type="number" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm"></div>
                    <div><label class="mb-1 block text-xs text-slate-400">{{ __('installer.database') }}</label><input wire:model="dbDatabase" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm"></div>
                    <div><label class="mb-1 block text-xs text-slate-400">{{ __('installer.username') }}</label><input wire:model="dbUsername" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm"></div>
                    <div class="sm:col-span-2"><label class="mb-1 block text-xs text-slate-400">{{ __('installer.password') }}</label><input wire:model="dbPassword" type="password" autocomplete="new-password" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm"></div>
                    @if (($databaseStatus['status'] ?? '') === 'ok')
                        <div class="sm:col-span-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs text-emerald-300">{{ $databaseStatus['message'] }} {{ $databaseStatus['version'] ?? '' }}</div>
                    @endif
                    <div class="sm:col-span-2 flex justify-between">
                        <button type="button" wire:click="back" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">{{ __('common.back') }}</button>
                        <div class="flex gap-3">
                            <button type="button" wire:click="testDatabase" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">{{ __('installer.test_connection') }}</button>
                            <button type="submit" class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold">{{ __('common.continue') }}</button>
                        </div>
                    </div>
                </form>
            @elseif ($step === 4)
                <h2 class="text-xl font-semibold">{{ __('installer.administrator_title') }}</h2>
                <p class="mt-1 text-sm text-slate-400">{{ __('installer.administrator_description') }}</p>
                <form wire:submit="continueFromAdmin" class="mt-6 space-y-4">
                    <div>
                        <label class="mb-1 block text-xs text-slate-400">{{ __('installer.name') }}</label>
                        <input wire:model="adminName" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                        @error('adminName') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-slate-400">{{ __('installer.email') }}</label>
                        <input wire:model="adminEmail" type="email" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                        @error('adminEmail') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs text-slate-400">{{ __('installer.password') }}</label>
                            <input wire:model="adminPassword" type="password" autocomplete="new-password" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                            @error('adminPassword') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-slate-400">{{ __('installer.confirm_password') }}</label>
                            <input wire:model="adminPasswordConfirmation" type="password" autocomplete="new-password" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                            @error('adminPasswordConfirmation') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="flex justify-between">
                        <button type="button" wire:click="back" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">{{ __('common.back') }}</button>
                        <button type="submit" class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold">{{ __('installer.save_administrator') }}</button>
                    </div>
                </form>
            @elseif ($step === 5)
                <h2 class="text-xl font-semibold">{{ __('installer.services_title') }}</h2>
                <p class="mt-1 text-sm text-slate-400">{{ __('installer.services_description') }}</p>
                <div class="mt-6 grid gap-3 sm:grid-cols-2">
                    @foreach ($serviceStatus as $service => $status)
                        <div class="rounded-xl border border-slate-800 p-4">
                            <div class="flex items-center justify-between"><span class="text-sm capitalize">{{ $service }}</span><span class="text-xs {{ ($status['status'] ?? '') === 'ok' ? 'text-emerald-400' : (($status['status'] ?? '') === 'warning' ? 'text-amber-400' : 'text-rose-400') }}">{{ $status['status'] ?? __('common.processing') }}</span></div>
                            <p class="mt-2 text-xs text-slate-500">{{ $status['message'] ?? '' }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="mt-6 flex justify-between">
                    <button type="button" wire:click="back" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">{{ __('common.back') }}</button>
                    <div class="flex gap-3">
                        <button type="button" wire:click="testServices" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">{{ __('installer.test_again') }}</button>
                        <button type="button" wire:click="continueFromServices" class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold">{{ __('common.continue') }}</button>
                    </div>
                </div>
            @elseif ($step === 6)
                <h2 class="text-xl font-semibold">{{ __('installer.migrations_title') }}</h2>
                <p class="mt-1 text-sm text-slate-400">{{ __('installer.migrations_description') }}</p>
                <div class="mt-6 space-y-3">
                    @foreach ($migrationStatus as $result)
                        <div class="rounded-xl border border-slate-800 p-4">
                            <div class="flex justify-between"><span class="text-sm">{{ $result['step'] }}</span><span class="text-xs {{ $result['status'] === 'ok' ? 'text-emerald-400' : 'text-rose-400' }}">{{ $result['status'] }}</span></div>
                            <p class="mt-2 break-all text-xs text-slate-500">{{ $result['message'] }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="mt-6 flex justify-between">
                    <button type="button" wire:click="back" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">{{ __('common.back') }}</button>
                    <button type="button" wire:click="runMigrationsAndSetup" class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold">{{ __('installer.execute_setup') }}</button>
                </div>
            @elseif ($step === 7)
                <h2 class="text-xl font-semibold">{{ __('installer.initial_data_title') }}</h2>
                <p class="mt-1 text-sm text-slate-400">{{ __('installer.initial_data_description') }}</p>
                <div class="mt-6 grid gap-4 sm:grid-cols-2">
                    <label class="cursor-pointer rounded-xl border p-5 {{ $demoMode === 'clean' ? 'border-[#6D4AFF] bg-[#6D4AFF]/10' : 'border-slate-800' }}">
                        <input type="radio" wire:model="demoMode" value="clean" class="mr-2"> {{ __('installer.clean_install') }}
                        <p class="mt-2 text-xs text-slate-500">{{ __('installer.clean_description') }}</p>
                    </label>
                    <label class="cursor-pointer rounded-xl border p-5 {{ $demoMode === 'demo' ? 'border-[#6D4AFF] bg-[#6D4AFF]/10' : 'border-slate-800' }}">
                        <input type="radio" wire:model="demoMode" value="demo" class="mr-2"> {{ __('installer.demo_data') }}
                        <p class="mt-2 text-xs text-slate-500">{{ __('installer.demo_description') }}</p>
                    </label>
                </div>
                @if ($demoApiKey)
                    <div class="mt-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs">
                        <p class="font-semibold text-amber-300">{{ __('installer.demo_key_title') }}</p>
                        <p class="mt-2 break-all font-mono text-white">{{ $demoApiKey }}</p>
                        <p class="mt-2 text-slate-400">{{ __('installer.demo_key_description') }}</p>
                    </div>
                @endif
                <div class="mt-6 flex justify-between">
                    <button type="button" wire:click="back" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">{{ __('common.back') }}</button>
                    <button type="button" wire:click="createDemoData" class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold">{{ __('installer.configure_data') }}</button>
                </div>
            @else
                <div class="text-center">
                    <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-[#15D0A5]/15 text-3xl text-[#15D0A5]">✓</div>
                    <h2 class="mt-4 text-xl font-semibold">{{ __('installer.installed_title') }}</h2>
                    <p class="mt-2 text-sm text-slate-400">{{ __('installer.installed_description') }}</p>
                    @if (! empty($demoStatus['message']))
                        <p class="mx-auto mt-4 max-w-md rounded-lg border border-slate-700 bg-slate-950/40 p-3 text-xs text-slate-300">{{ $demoStatus['message'] }}</p>
                    @endif
                    <button type="button" wire:click="finalize" class="mt-6 rounded-lg bg-[#15D0A5] px-6 py-2 text-sm font-semibold text-slate-950">{{ __('installer.finalize') }}</button>
                </div>
            @endif
        </section>
    </div>
</div>
