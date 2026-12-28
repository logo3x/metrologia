@extends('publico.layout')

@section('titulo', 'Enlace no disponible')

@section('contenido')
    <div class="rounded-2xl bg-white p-6 text-center shadow-sm ring-1 ring-slate-200">
        <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-slate-100 text-3xl text-slate-500" aria-hidden="true">?</div>
        <h1 class="mt-3 text-xl font-bold text-slate-800">Este enlace no está disponible</h1>
        <p class="mt-2 text-sm text-slate-600">
            Puede que se haya escrito mal, que haya vencido o que el laboratorio lo haya desactivado.
        </p>
        <div class="mt-5 flex flex-col gap-2 sm:flex-row sm:justify-center">
            <a href="{{ route('verificacion') }}" class="rounded-lg bg-marca px-5 py-2.5 font-semibold text-white hover:bg-marca-oscuro">Verificar un certificado</a>
            <a href="{{ route('seguimiento') }}" class="rounded-lg px-5 py-2.5 font-semibold text-marca ring-1 ring-marca/30 hover:bg-marca/5">Seguimiento de órdenes</a>
        </div>
    </div>
@endsection
