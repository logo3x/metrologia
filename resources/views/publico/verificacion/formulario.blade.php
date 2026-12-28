@extends('publico.layout')

@section('titulo', 'Verificar certificado')

@section('contenido')
    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <h1 class="text-xl font-bold text-marca">Verificar un certificado</h1>
        <p class="mt-1 text-sm text-slate-600">
            Escriba el código impreso en la etiqueta o en el certificado (empieza por <span class="font-mono font-semibold">VER-</span>).
            También puede escanear el código QR con la cámara del celular.
        </p>

        @if ($errors->any())
            <div class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700 ring-1 ring-red-200" role="alert">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('verificacion.consultar') }}" class="mt-5 space-y-4">
            @csrf
            <div>
                <label for="codigo" class="block text-sm font-medium">Código de verificación</label>
                <input id="codigo" name="codigo" value="{{ old('codigo') }}" required maxlength="20"
                       autocomplete="off" autocapitalize="characters" placeholder="VER-7K4QM"
                       class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-3 font-mono text-lg uppercase tracking-widest focus:border-marca focus:ring-2 focus:ring-marca/30 focus:outline-none">
            </div>
            <button type="submit" class="w-full rounded-lg bg-marca px-4 py-3 text-base font-semibold text-white hover:bg-marca-oscuro focus:ring-2 focus:ring-marca/40 focus:outline-none">
                Verificar
            </button>
        </form>
    </div>

    <p class="mt-4 text-center text-sm text-slate-600">
        ¿Quiere saber cómo va su orden? <a href="{{ route('seguimiento') }}" class="font-medium text-marca underline">Consulte el seguimiento</a>.
    </p>
@endsection
