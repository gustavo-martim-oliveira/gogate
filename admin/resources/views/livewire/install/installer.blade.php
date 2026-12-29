<div class="w-full">
    <div class="mb-6 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#6D4AFF]/20 text-lg font-bold text-[#A99AFF] ring-1 ring-[#6D4AFF]/40">GG</span>
            <div>
                <p class="text-lg font-semibold">GoGate</p>
                <p class="text-xs text-slate-400">Assistente de instalação</p>
            </div>
        </div>
        <span class="text-xs text-slate-500">Etapa {{ $step }} de 7</span>
    </div>

    <div class="mb-6 h-1.5 overflow-hidden rounded-full bg-slate-800">
        <div class="h-full rounded-full bg-[#6D4AFF] transition-all" style="width: {{ $step / 7 * 100 }}%"></div>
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
                1 => 'Verificação',
                2 => 'Banco de dados',
                3 => 'Administrador',
                4 => 'Serviços',
                5 => 'Migrations',
                6 => 'Dados iniciais',
                7 => 'Conclusão',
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
                <h2 class="text-xl font-semibold">Verificação do ambiente</h2>
                <p class="mt-1 text-sm text-slate-400">Confira os requisitos obrigatórios antes de continuar.</p>
                <div class="mt-6 space-y-3">
                    @foreach ($requirements as $key => $requirement)
                        <div class="flex items-center justify-between rounded-xl border border-slate-800 bg-slate-950/40 p-4">
                            <div>
                                <p class="text-sm text-slate-200">{{ str_replace('_', ' ', ucfirst($key)) }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $requirement['message'] }}</p>
                            </div>
                            <span class="rounded-full px-3 py-1 text-xs {{ $requirement['ok'] ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300' }}">
                                {{ $requirement['ok'] ? 'OK' : 'Obrigatório' }}
                            </span>
                        </div>
                    @endforeach
                </div>
                <div class="mt-6 flex justify-end">
                    <button type="button" wire:click="refreshRequirements" class="mr-3 rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">Atualizar</button>
                    <button type="button"
                            wire:click="continueFromRequirements"
                            @disabled(collect($requirements)->contains(fn ($item) => $item['required'] && ! $item['ok']))
                            class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-40">
                        Continuar
                    </button>
                </div>
            @elseif ($step === 2)
                <h2 class="text-xl font-semibold">Configuração do PostgreSQL</h2>
                <p class="mt-1 text-sm text-slate-400">No Docker Compose, utilize <span class="font-mono text-slate-300">postgres</span> como host.</p>
                <form wire:submit="continueFromDatabase" class="mt-6 grid gap-4 sm:grid-cols-2">
                    <div><label class="mb-1 block text-xs text-slate-400">Host</label><input wire:model="dbHost" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm"></div>
                    <div><label class="mb-1 block text-xs text-slate-400">Porta</label><input wire:model="dbPort" type="number" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm"></div>
                    <div><label class="mb-1 block text-xs text-slate-400">Banco</label><input wire:model="dbDatabase" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm"></div>
                    <div><label class="mb-1 block text-xs text-slate-400">Usuário</label><input wire:model="dbUsername" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm"></div>
                    <div class="sm:col-span-2"><label class="mb-1 block text-xs text-slate-400">Senha</label><input wire:model="dbPassword" type="password" autocomplete="new-password" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm"></div>
                    @if (($databaseStatus['status'] ?? '') === 'ok')
                        <div class="sm:col-span-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs text-emerald-300">{{ $databaseStatus['message'] }} {{ $databaseStatus['version'] ?? '' }}</div>
                    @endif
                    <div class="sm:col-span-2 flex justify-between">
                        <button type="button" wire:click="back" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">Voltar</button>
                        <div class="flex gap-3">
                            <button type="button" wire:click="testDatabase" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">Testar conexão</button>
                            <button type="submit" class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold">Continuar</button>
                        </div>
                    </div>
                </form>
            @elseif ($step === 3)
                <h2 class="text-xl font-semibold">Primeiro administrador</h2>
                <p class="mt-1 text-sm text-slate-400">A conta receberá a role Super Admin e todas as permissões.</p>
                <form wire:submit="continueFromAdmin" class="mt-6 space-y-4">
                    <div>
                        <label class="mb-1 block text-xs text-slate-400">Nome</label>
                        <input wire:model="adminName" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                        @error('adminName') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-slate-400">E-mail</label>
                        <input wire:model="adminEmail" type="email" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                        @error('adminEmail') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs text-slate-400">Senha</label>
                            <input wire:model="adminPassword" type="password" autocomplete="new-password" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                            @error('adminPassword') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs text-slate-400">Confirmar senha</label>
                            <input wire:model="adminPasswordConfirmation" type="password" autocomplete="new-password" class="w-full rounded-lg border-slate-700 bg-slate-950 px-3 py-2 text-sm">
                            @error('adminPasswordConfirmation') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="flex justify-between">
                        <button type="button" wire:click="back" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">Voltar</button>
                        <button type="submit" class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold">Salvar administrador</button>
                    </div>
                </form>
            @elseif ($step === 4)
                <h2 class="text-xl font-semibold">Serviços</h2>
                <p class="mt-1 text-sm text-slate-400">PostgreSQL e Redis são obrigatórios. Reverb e Gateway são apresentados como avisos quando indisponíveis.</p>
                <div class="mt-6 grid gap-3 sm:grid-cols-2">
                    @foreach ($serviceStatus as $service => $status)
                        <div class="rounded-xl border border-slate-800 p-4">
                            <div class="flex items-center justify-between"><span class="text-sm capitalize">{{ $service }}</span><span class="text-xs {{ ($status['status'] ?? '') === 'ok' ? 'text-emerald-400' : (($status['status'] ?? '') === 'warning' ? 'text-amber-400' : 'text-rose-400') }}">{{ $status['status'] ?? 'Não testado' }}</span></div>
                            <p class="mt-2 text-xs text-slate-500">{{ $status['message'] ?? '' }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="mt-6 flex justify-between">
                    <button type="button" wire:click="back" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">Voltar</button>
                    <div class="flex gap-3">
                        <button type="button" wire:click="testServices" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">Testar novamente</button>
                        <button type="button" wire:click="continueFromServices" class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold">Continuar</button>
                    </div>
                </div>
            @elseif ($step === 5)
                <h2 class="text-xl font-semibold">Migrations e configuração inicial</h2>
                <p class="mt-1 text-sm text-slate-400">Serão executadas apenas migrations pendentes; dados existentes não serão apagados.</p>
                <div class="mt-6 space-y-3">
                    @foreach ($migrationStatus as $result)
                        <div class="rounded-xl border border-slate-800 p-4">
                            <div class="flex justify-between"><span class="text-sm">{{ $result['step'] }}</span><span class="text-xs {{ $result['status'] === 'ok' ? 'text-emerald-400' : 'text-rose-400' }}">{{ $result['status'] }}</span></div>
                            <p class="mt-2 break-all text-xs text-slate-500">{{ $result['message'] }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="mt-6 flex justify-between">
                    <button type="button" wire:click="back" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">Voltar</button>
                    <button type="button" wire:click="runMigrationsAndSetup" class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold">Executar e configurar</button>
                </div>
            @elseif ($step === 6)
                <h2 class="text-xl font-semibold">Dados iniciais</h2>
                <p class="mt-1 text-sm text-slate-400">Escolha uma instalação limpa ou dados demonstrativos claramente identificados e inativos.</p>
                <div class="mt-6 grid gap-4 sm:grid-cols-2">
                    <label class="cursor-pointer rounded-xl border p-5 {{ $demoMode === 'clean' ? 'border-[#6D4AFF] bg-[#6D4AFF]/10' : 'border-slate-800' }}">
                        <input type="radio" wire:model="demoMode" value="clean" class="mr-2"> Instalação limpa
                        <p class="mt-2 text-xs text-slate-500">Cria apenas permissões, roles e o administrador.</p>
                    </label>
                    <label class="cursor-pointer rounded-xl border p-5 {{ $demoMode === 'demo' ? 'border-[#6D4AFF] bg-[#6D4AFF]/10' : 'border-slate-800' }}">
                        <input type="radio" wire:model="demoMode" value="demo" class="mr-2"> Dados de demonstração
                        <p class="mt-2 text-xs text-slate-500">Cria entidades Demo inativas, com chave revogável.</p>
                    </label>
                </div>
                @if ($demoApiKey)
                    <div class="mt-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs">
                        <p class="font-semibold text-amber-300">API Key de demonstração — exibida uma única vez</p>
                        <p class="mt-2 break-all font-mono text-white">{{ $demoApiKey }}</p>
                        <p class="mt-2 text-slate-400">A chave é armazenada apenas pelo hash. Revogue-a no painel de API Keys antes de usar em produção.</p>
                    </div>
                @endif
                <div class="mt-6 flex justify-between">
                    <button type="button" wire:click="back" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">Voltar</button>
                    <button type="button" wire:click="createDemoData" class="rounded-lg bg-[#6D4AFF] px-5 py-2 text-sm font-semibold">Configurar dados</button>
                </div>
            @else
                <div class="text-center">
                    <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-[#15D0A5]/15 text-3xl text-[#15D0A5]">✓</div>
                    <h2 class="mt-4 text-xl font-semibold">GoGate instalado</h2>
                    <p class="mt-2 text-sm text-slate-400">Todas as etapas obrigatórias foram concluídas.</p>
                    @if (! empty($demoStatus['message']))
                        <p class="mx-auto mt-4 max-w-md rounded-lg border border-slate-700 bg-slate-950/40 p-3 text-xs text-slate-300">{{ $demoStatus['message'] }}</p>
                    @endif
                    <button type="button" wire:click="finalize" class="mt-6 rounded-lg bg-[#15D0A5] px-6 py-2 text-sm font-semibold text-slate-950">Finalizar e ir para login</button>
                </div>
            @endif
        </section>
    </div>
</div>
