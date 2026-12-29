<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? __('authentication.title') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 antialiased selection:bg-cyan-500/30 selection:text-cyan-200">
    <div class="relative flex min-h-screen items-center justify-center p-6">
        <form method="POST" action="{{ route('locale.update') }}" class="absolute right-6 top-6">
            @csrf
            <label class="sr-only" for="guest-gogate-locale">{{ __('common.language') }}</label>
            <select id="guest-gogate-locale" name="locale" onchange="this.form.submit()" class="rounded-md border-slate-700 bg-slate-900 px-2 py-1 text-xs text-slate-300">
                @foreach ($availableLocales as $localeCode => $locale)
                    <option value="{{ $localeCode }}" @selected($currentLocale === $localeCode)>{{ $locale['name'] }}</option>
                @endforeach
            </select>
        </form>
        {{ $slot }}
    </div>

    @livewireScripts
</body>
</html>
