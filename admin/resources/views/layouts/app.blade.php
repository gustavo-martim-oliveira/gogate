<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'GoGate — API Gateway Control Plane' }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 antialiased selection:bg-cyan-500/30 selection:text-cyan-200">
    <div class="flex min-h-screen flex-col lg:flex-row">
        <!-- Sidebar Navigation -->
        <aside class="flex w-full flex-col border-b border-slate-800/80 bg-slate-900/90 lg:w-64 lg:shrink-0 lg:border-b-0 lg:border-r">
            <div class="flex h-16 items-center justify-between border-b border-slate-800/80 px-5">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-cyan-500/15 text-sm font-bold text-cyan-400 ring-1 ring-cyan-500/30">
                        GG
                    </span>
                    <div>
                        <span class="block text-sm font-semibold tracking-wide text-white">GoGate</span>
                        <span class="block text-[11px] text-slate-400">API Gateway</span>
                    </div>
                </a>
                <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[11px] font-medium text-emerald-400 ring-1 ring-emerald-500/25">
                    v{{ config('gogate.version') }}
                </span>
            </div>

            @php
                $navItems = [
                    ['route' => 'dashboard', 'label' => 'Overview', 'permission' => 'dashboard.view', 'section' => 'Visão Geral'],
                    ['route' => 'routes.index', 'label' => 'Routes', 'permission' => 'routes.view', 'section' => 'Gateway'],
                    ['route' => 'upstreams.index', 'label' => 'Upstreams & Targets', 'permission' => 'upstreams.view', 'section' => 'Gateway'],
                    ['route' => 'clients.index', 'label' => 'API Clients', 'permission' => 'api_clients.manage', 'section' => 'Gateway'],
                    ['route' => 'api-keys.index', 'label' => 'API Keys', 'permission' => 'api_keys.manage', 'section' => 'Gateway'],
                    ['route' => 'rate-limits.index', 'label' => 'Rate Limits', 'permission' => 'rate_limits.manage', 'section' => 'Gateway'],
                    ['route' => 'gateway-request-logs.index', 'label' => 'Gateway Request Logs', 'permission' => 'gateway_requests.view', 'section' => 'Observabilidade'],
                    ['route' => 'incidents.index', 'label' => 'Incidentes e Alertas', 'permission' => 'incidents.view', 'section' => 'Observabilidade'],
                    ['route' => 'audit-logs.index', 'label' => 'Logs de Auditoria', 'permission' => 'audit_logs.view', 'section' => 'Observabilidade'],
                    ['route' => 'infra.redis', 'label' => 'Redis', 'permission' => 'redis.view', 'section' => 'Infraestrutura'],
                    ['route' => 'infra.database', 'label' => 'Database', 'permission' => 'database.view', 'section' => 'Infraestrutura'],
                    ['route' => 'infra.reverb', 'label' => 'Reverb', 'permission' => 'reverb.view', 'section' => 'Infraestrutura'],
                    ['route' => 'users.index', 'label' => 'Usuários', 'permission' => 'users.view', 'section' => 'Administração'],
                    ['route' => 'roles.index', 'label' => 'Roles & Permissions', 'permission' => 'roles.view', 'section' => 'Administração'],
                ];
            @endphp

            <nav class="flex-1 space-y-1 p-4 text-sm">
                <p class="px-3 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                    Control Plane
                </p>
                @foreach ($navItems as $item)
                    @continue(! auth()->user()?->can($item['permission']))
                    @if (! isset($currentNavSection) || $currentNavSection !== $item['section'])
                        @php $currentNavSection = $item['section']; @endphp
                        <p class="mt-3 px-3 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-500">{{ $item['section'] }}</p>
                    @endif
                    @php $active = request()->routeIs($item['route']); @endphp
                    <a href="{{ route($item['route']) }}"
                       class="flex items-center justify-between rounded-lg px-3 py-2 font-medium transition {{ $active ? 'bg-cyan-500/10 text-cyan-300 ring-1 ring-cyan-500/20' : 'text-slate-400 hover:bg-slate-800/60 hover:text-slate-200' }}">
                        <span>{{ $item['label'] }}</span>
                        @if ($active)
                            <span class="h-2 w-2 rounded-full bg-cyan-400"></span>
                        @elseif ($item['route'] === 'incidents.index')
                            @php $openIncidentCount = \App\Models\Incident::query()->whereIn('status', ['OPEN', 'INVESTIGATING'])->count(); @endphp
                            @if ($openIncidentCount > 0)
                                <span class="rounded-full bg-rose-500 px-2 py-0.5 text-[10px] font-semibold text-white">{{ $openIncidentCount }}</span>
                            @endif
                        @endif
                    </a>
                @endforeach
            </nav>

            @auth
                <div class="border-t border-slate-800/80 p-4">
                    <div class="mb-3 truncate">
                        <p class="truncate text-xs font-medium text-slate-200">{{ auth()->user()->name }}</p>
                        <p class="truncate text-[11px] text-slate-500">{{ auth()->user()->email }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"
                                class="w-full rounded-lg border border-slate-700 bg-slate-800/70 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:border-slate-600 hover:bg-slate-800 hover:text-white">
                            Sign out
                        </button>
                    </form>
                </div>
            @endauth
        </aside>

        <!-- Main Content -->
        <div class="flex flex-1 flex-col">
            <header class="flex h-16 items-center justify-between border-b border-slate-800/80 bg-slate-900/50 px-6 backdrop-blur">
                <div>
                    <h1 class="text-sm font-semibold text-white">{{ $title ?? 'Control Plane' }}</h1>
                    <p class="text-xs text-slate-400">Go Core + Laravel 13 + Livewire 4 + Reverb</p>
                </div>
                <div class="flex items-center gap-3 text-xs text-slate-400">
                    <span class="inline-flex items-center gap-1.5 rounded-md border border-slate-800 bg-slate-900 px-2.5 py-1">
                        <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                        Control Plane Active
                    </span>
                </div>
            </header>

            <main class="flex-1 p-6">
                {{ $slot }}
            </main>
        </div>
    </div>

    @livewireScripts
    @if (session('success') || session('status'))
        <div data-gogate-toast="success" class="hidden">{{ session('success') ?? session('status') }}</div>
    @endif
    @if (session('error'))
        <div data-gogate-toast="error" class="hidden">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div data-gogate-toast="error" class="hidden">{{ $errors->first() }}</div>
    @endif
    <script>
        window.addEventListener('DOMContentLoaded', () => {
            if (!window.Echo) {
                return;
            }

            window.Echo.channel('gogate.operations')
                .listen('.gogate.operation', () => {
                    if (window.Livewire) {
                        window.Livewire.dispatch('gogate-operation');
                    }
                });

            const seenIncidentAlerts = new Set();
            const showIncidentToast = (event) => {
                if (window.Livewire) {
                    window.Livewire.dispatch('gogate-incident-alert');
                }
                if (event.type === 'upstream_recovering') {
                    return;
                }
                const eventKey = event.id + ':' + event.type;
                if (seenIncidentAlerts.has(eventKey) || sessionStorage.getItem('gogate-alert:' + eventKey)) {
                    return;
                }
                seenIncidentAlerts.add(eventKey);
                sessionStorage.setItem('gogate-alert:' + eventKey, '1');

                const toast = document.createElement('div');
                const severityColor = event.severity === 'critical'
                    ? 'border-rose-500/50 bg-rose-950'
                    : (event.severity === 'warning' ? 'border-amber-500/50 bg-amber-950' : 'border-emerald-500/50 bg-emerald-950');
                toast.className = 'fixed bottom-6 right-6 z-50 max-w-sm rounded-xl border p-4 text-sm text-white shadow-2xl ' + severityColor;
                const title = document.createElement('strong');
                title.className = 'block';
                title.textContent = event.title || 'Alerta do GoGate';
                const detail = document.createElement('span');
                detail.className = 'mt-1 block text-xs text-slate-200';
                detail.textContent = (event.upstream || 'Gateway') + (event.route ? ' · ' + event.route : '');
                const actions = document.createElement('div');
                actions.className = 'mt-3 flex items-center justify-between';
                const link = document.createElement('a');
                link.className = 'text-xs text-cyan-300';
                link.href = /^\/incidents\?/.test(event.url || '') ? event.url : '/incidents';
                link.textContent = 'Abrir incidente';
                const dismiss = document.createElement('button');
                dismiss.type = 'button';
                dismiss.className = 'text-xs text-slate-300';
                dismiss.textContent = 'Dispensar';
                dismiss.addEventListener('click', () => toast.remove());
                actions.append(link, dismiss);
                toast.append(title, detail, actions);
                document.body.appendChild(toast);
                setTimeout(() => toast.remove(), 12000);
            };

            window.Echo.private('gogate.incidents')
                .listen('.incident.alert', (event) => {
                    showIncidentToast(event);
                });

            window.Echo.connector.pusher.connection.bind('connected', () => {
                if (window.Livewire) {
                    window.Livewire.dispatch('gogate-incident-alert');
                }
            });
        });
    </script>
</body>
</html>
