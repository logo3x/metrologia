<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#0057a8">
    <title>@yield('titulo', 'Seguimiento') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased">
    <header class="border-b-4 border-acento bg-white">
        <div class="mx-auto flex max-w-2xl items-center justify-between gap-4 px-4 py-3">
            <img src="{{ asset('images/logo-protexa.png') }}" alt="Protexa" class="h-8 w-auto">
            <span class="text-center text-xs font-semibold uppercase tracking-wide text-marca">Laboratorio de metrología</span>
            <img src="{{ asset('images/logo-confipetrol.png') }}" alt="Confipetrol" class="h-8 w-auto">
        </div>
    </header>

    <main class="mx-auto max-w-2xl px-4 py-6">
        @yield('contenido')
    </main>

    <footer class="mx-auto max-w-2xl px-4 pb-8 text-center text-xs text-slate-500">
        <nav class="mb-2 space-x-3">
            <a href="{{ route('seguimiento') }}" class="underline hover:text-marca">Seguimiento de órdenes</a>
            <a href="{{ route('verificacion') }}" class="underline hover:text-marca">Verificar un certificado</a>
        </nav>
        {{ config('app.name') }} · Barrancabermeja
    </footer>
</body>
</html>
