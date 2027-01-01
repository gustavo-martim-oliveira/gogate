<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? __('navigation.control_plane').' — GoGate' }}</title>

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
                    ['route' => 'dashboard', 'label' => __('navigation.overview'), 'permission' => 'dashboard.view', 'section' => __('navigation.overview')],
                    ['route' => 'routes.index', 'label' => __('navigation.routes'), 'permission' => 'routes.view', 'section' => __('navigation.gateway')],
                    ['route' => 'upstreams.index', 'label' => __('navigation.upstreams_targets'), 'permission' => 'upstreams.view', 'section' => __('navigation.gateway')],
                    ['route' => 'clients.index', 'label' => __('navigation.api_clients'), 'permission' => 'api_clients.manage', 'section' => __('navigation.gateway')],
                    ['route' => 'api-keys.index', 'label' => __('navigation.api_keys'), 'permission' => 'api_keys.manage', 'section' => __('navigation.gateway')],
                    ['route' => 'rate-limits.index', 'label' => __('navigation.rate_limits'), 'permission' => 'rate_limits.manage', 'section' => __('navigation.gateway')],
                    ['route' => 'gateway-request-logs.index', 'label' => __('navigation.gateway_logs'), 'permission' => 'gateway_requests.view', 'section' => __('navigation.observability')],
                    ['route' => 'incidents.index', 'label' => __('navigation.incidents'), 'permission' => 'incidents.view', 'section' => __('navigation.observability')],
                    ['route' => 'audit-logs.index', 'label' => __('navigation.audit_logs'), 'permission' => 'audit_logs.view', 'section' => __('navigation.observability')],
                    ['route' => 'infra.redis', 'label' => __('navigation.redis'), 'permission' => 'redis.view', 'section' => __('navigation.infrastructure')],
                    ['route' => 'infra.database', 'label' => __('navigation.database'), 'permission' => 'database.view', 'section' => __('navigation.infrastructure')],
                    ['route' => 'infra.reverb', 'label' => __('navigation.reverb'), 'permission' => 'reverb.view', 'section' => __('navigation.infrastructure')],
                    ['route' => 'users.index', 'label' => __('navigation.users'), 'permission' => 'users.view', 'section' => __('navigation.administration')],
                    ['route' => 'roles.index', 'label' => __('navigation.roles_permissions'), 'permission' => 'roles.view', 'section' => __('navigation.administration')],
                    ['route' => 'integrations.index', 'label' => __('navigation.integrations'), 'permission' => 'integrations.manage', 'section' => __('navigation.operations')],
                    ['route' => 'slack.index', 'label' => __('navigation.slack'), 'permission' => 'slack.manage', 'section' => __('navigation.operations')],
                    ['route' => 'backups.index', 'label' => __('navigation.backups'), 'permissions' => ['backups.create', 'backups.download', 'backups.delete'], 'section' => __('navigation.operations')],
                    ['route' => 'exports.index', 'label' => __('navigation.exports'), 'permissions' => ['exports.request_logs', 'exports.audit_logs', 'exports.routes'], 'section' => __('navigation.operations')],
                ];
            @endphp

            <nav class="flex-1 space-y-1 p-4 text-sm">
                <p class="px-3 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                    {{ __('navigation.control_plane') }}
                </p>
                @foreach ($navItems as $item)
                    @php
                        $allowed = isset($item['permissions'])
                            ? auth()->user()?->canAny($item['permissions'])
                            : auth()->user()?->can($item['permission']);
                    @endphp
                    @continue(! $allowed)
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
                            {{ __('navigation.sign_out') }}
                        </button>
                    </form>
                </div>
            @endauth
        </aside>

        <!-- Main Content -->
        <div class="flex flex-1 flex-col">
            <header class="flex h-16 items-center justify-between border-b border-slate-800/80 bg-slate-900/50 px-6 backdrop-blur">
                <div>
                    <h1 class="text-sm font-semibold text-white">{{ $title ?? __('navigation.control_plane') }}</h1>
                    <p class="text-xs text-slate-400">Go Core + Laravel 13 + Livewire 4 + Reverb</p>
                </div>
                <div class="flex items-center gap-3 text-xs text-slate-400">
                    <form method="POST" action="{{ route('locale.update') }}" class="flex items-center">
                        @csrf
                        <label class="sr-only" for="gogate-locale">{{ __('common.language') }}</label>
                        <select id="gogate-locale" name="locale" onchange="this.form.submit()" class="rounded-md border-slate-700 bg-slate-900 px-2 py-1 text-xs text-slate-300">
                            @foreach ($availableLocales as $localeCode => $locale)
                                <option value="{{ $localeCode }}" @selected($currentLocale === $localeCode)>
                                    {{ $locale['name'] }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                    <span class="inline-flex items-center gap-1.5 rounded-md border border-slate-800 bg-slate-900 px-2.5 py-1">
                        <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                        {{ __('navigation.control_plane') }} — {{ __('common.active') }}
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
                title.textContent = event.title || @json(__('notifications.incident_alert'));
                const detail = document.createElement('span');
                detail.className = 'mt-1 block text-xs text-slate-200';
                detail.textContent = (event.upstream || 'Gateway') + (event.route ? ' · ' + event.route : '');
                const actions = document.createElement('div');
                actions.className = 'mt-3 flex items-center justify-between';
                const link = document.createElement('a');
                link.className = 'text-xs text-cyan-300';
                link.href = /^\/incidents\?/.test(event.url || '') ? event.url : '/incidents';
                link.textContent = @json(__('notifications.open_incident'));
                const dismiss = document.createElement('button');
                dismiss.type = 'button';
                dismiss.className = 'text-xs text-slate-300';
                dismiss.textContent = @json(__('notifications.dismiss'));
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
