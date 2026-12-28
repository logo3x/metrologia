@extends('publico.layout')

@section('titulo', 'Consultar mi orden')

@section('contenido')
    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <h1 class="text-xl font-bold text-marca">¿Cómo van mis equipos?</h1>
        <p class="mt-1 text-sm text-slate-600">
            Escriba el código de su orden (llegó en el correo de recepción) y, por seguridad,
            el NIT o cédula del cliente, o el correo donde recibió el aviso.
        </p>

        @if ($errors->any())
            <div class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700 ring-1 ring-red-200" role="alert">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('seguimiento.consultar') }}" class="mt-5 space-y-4">
            @csrf
            <div>
                <label for="codigo" class="block text-sm font-medium">Código de la orden</label>
                <input id="codigo" name="codigo" value="{{ old('codigo', request('codigo')) }}" required maxlength="20"
                       autocomplete="off" autocapitalize="characters" placeholder="MET-{{ now()->year }}-00001"
                       class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-3 font-mono text-lg uppercase tracking-wide focus:border-marca focus:ring-2 focus:ring-marca/30 focus:outline-none">
            </div>
            <div>
                <label for="dato" class="block text-sm font-medium">NIT, cédula o correo</label>
                <input id="dato" name="dato" required maxlength="150" autocomplete="off"
                       placeholder="900123456 o correo@empresa.com"
                       class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-3 text-lg focus:border-marca focus:ring-2 focus:ring-marca/30 focus:outline-none">
            </div>
            <button type="submit" class="w-full rounded-lg bg-marca px-4 py-3 text-base font-semibold text-white hover:bg-marca-oscuro focus:ring-2 focus:ring-marca/40 focus:outline-none">
                Consultar
            </button>
        </form>
    </div>
@endsection
