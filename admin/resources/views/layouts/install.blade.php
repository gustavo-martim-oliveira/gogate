<!DOCTYPE html>
<html lang="pt-BR" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Instalar GoGate' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-[#0B1020] text-[#F8FAFC] antialiased">
    <main class="mx-auto flex min-h-screen max-w-5xl items-center px-4 py-10">
        {{ $slot }}
    </main>
    @livewireScripts
</body>
</html>
