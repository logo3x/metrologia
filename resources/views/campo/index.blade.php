<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0B4A8B">
    <title>Modo campo · MetroLab Confipetrol</title>
    <link rel="icon" href="{{ asset('images/metrolab/favicon.svg') }}" type="image/svg+xml">
    <link rel="manifest" href="{{ asset('campo.webmanifest') }}">
    @vite(['resources/css/app.css', 'resources/js/campo.js'])
</head>
<body class="min-h-dvh bg-slate-100 font-sans text-slate-800 antialiased">
    {{--
        Modo campo (RF-15). Esta pantalla queda guardada en el dispositivo
        (service worker): abre y captura sin internet. Los datos viven en
        IndexedDB hasta que se sincronizan.
    --}}
    <div id="campo"
         data-datos="{{ route('filament.admin.campo.datos') }}"
         data-sincronizar="{{ route('filament.admin.campo.sincronizar') }}"
         data-panel="{{ url('/admin') }}"
         data-login="{{ url('/admin/login') }}"
         data-sw="{{ asset('campo-sw.js') }}"
         data-alcance="{{ route('filament.admin.campo') }}"
         data-usuario="{{ auth()->id() }}">

        <header class="sticky top-0 z-10 bg-marca text-white shadow">
            <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3">
                <div>
                    <p class="text-xs uppercase tracking-wide text-white/70">MetroLab Confipetrol</p>
                    <h1 class="text-lg leading-tight font-bold">Modo campo</h1>
                </div>
                <span id="conexion" class="rounded-full bg-white/15 px-3 py-1 text-xs font-semibold">…</span>
            </div>
            <div class="mx-auto flex max-w-3xl gap-2 px-4 pb-3">
                <button type="button" id="btn-descargar" class="flex-1 rounded-lg bg-white px-3 py-2.5 text-sm font-semibold text-marca disabled:opacity-50">Descargar trabajo</button>
                <button type="button" id="btn-sincronizar" class="flex-1 rounded-lg bg-acento px-3 py-2.5 text-sm font-semibold text-white disabled:opacity-50">Sincronizar</button>
            </div>
        </header>

        <div id="aviso" class="mx-auto hidden max-w-3xl px-4 pt-3"></div>

        <main id="vista" class="mx-auto max-w-3xl px-4 py-4">
            <p class="text-sm text-slate-500">Cargando…</p>
        </main>

        <footer class="mx-auto max-w-3xl px-4 pb-8 text-center text-xs text-slate-500">
            <p id="resumen-descarga"></p>
            <a href="{{ url('/admin') }}" class="mt-2 inline-block underline">Volver al panel</a>
        </footer>
    </div>

    <noscript>
        <p class="p-4 text-center">El modo campo necesita JavaScript.</p>
    </noscript>
</body>
</html>
