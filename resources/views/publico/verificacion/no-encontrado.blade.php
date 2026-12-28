@extends('publico.layout')

@section('titulo', 'Certificado no encontrado')

@section('contenido')
    <div class="rounded-2xl bg-white p-6 text-center shadow-sm ring-1 ring-red-200">
        <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-red-50 text-3xl text-red-700" aria-hidden="true">✕</div>
        <h1 class="mt-3 text-xl font-bold text-red-700">No existe un certificado con ese código</h1>
        <p class="mt-2 text-sm text-slate-600">
            Revise el código <span class="font-mono font-semibold">{{ $codigo }}</span>. Si lo escribió bien y la etiqueta
            dice que es nuestra, el documento podría no ser auténtico: comuníquese con el laboratorio.
        </p>
        <a href="{{ route('verificacion') }}" class="mt-5 inline-block rounded-lg bg-marca px-5 py-2.5 font-semibold text-white hover:bg-marca-oscuro">Intentar con otro código</a>
    </div>
@endsection
