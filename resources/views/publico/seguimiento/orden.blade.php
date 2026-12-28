@extends('publico.layout')

@section('titulo', $orden->codigo)

@section('contenido')
    @php
        $pasoActual = $orden->estaAnulada() ? -1 : $orden->estado->paso();
        $coloresEstado = [
            'recibido' => 'bg-slate-100 text-slate-700',
            'en_evaluacion' => 'bg-orange-100 text-orange-800',
            'en_calibracion' => 'bg-sky-100 text-sky-800',
            'en_revision' => 'bg-amber-100 text-amber-800',
            'listo_para_entrega' => 'bg-blue-100 text-blue-800',
            'entregado' => 'bg-green-100 text-green-800',
            'anulada' => 'bg-red-100 text-red-800',
        ];
    @endphp

    <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Orden de trabajo</p>
        <h1 class="font-mono text-2xl font-bold text-marca">{{ $orden->codigo }}</h1>
        <p class="mt-1 text-sm text-slate-600">
            {{ $orden->cliente->nombre }} · recibida el {{ $orden->recibido_at->format('d/m/Y \a \l\a\s H:i') }}
        </p>
        <span class="mt-3 inline-block rounded-full px-3 py-1 text-sm font-semibold {{ $coloresEstado[$orden->estado->value] }}">
            {{ $orden->estado->getLabel() }}
        </span>
    </div>

    @if ($orden->estaAnulada())
        <div class="mt-4 rounded-2xl bg-red-50 p-5 text-sm text-red-800 ring-1 ring-red-200">
            Esta orden fue anulada. Si tiene dudas, comuníquese con el laboratorio indicando el código.
        </div>
    @else
        <ol class="mt-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200" aria-label="Línea de tiempo">
            @foreach ($pasos as $paso)
                @php
                    $hecho = $paso->paso() < $pasoActual || ($paso->paso() === $pasoActual && $paso->value === 'entregado');
                    $actual = $paso->paso() === $pasoActual && ! $hecho;
                @endphp
                <li class="relative flex gap-4 pb-6 last:pb-0">
                    @unless ($loop->last)
                        <span class="absolute top-8 left-[15px] h-[calc(100%-2rem)] w-0.5 {{ $paso->paso() < $pasoActual ? 'bg-marca' : 'bg-slate-200' }}" aria-hidden="true"></span>
                    @endunless
                    <span @class([
                        'relative z-10 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                        'bg-marca text-white' => $hecho,
                        'bg-acento text-white ring-4 ring-acento/25' => $actual,
                        'bg-slate-200 text-slate-500' => ! $hecho && ! $actual,
                    ])>
                        @if ($hecho) ✓ @else {{ $loop->iteration }} @endif
                    </span>
                    <div class="pt-1">
                        <p @class(['font-semibold', 'text-slate-900' => $hecho || $actual, 'text-slate-400' => ! $hecho && ! $actual])>
                            {{ $paso->getLabel() }}
                        </p>
                        @if (isset($fechas[$paso->value]))
                            <p class="text-xs text-slate-500">{{ $fechas[$paso->value]->format('d/m/Y H:i') }}</p>
                        @elseif ($actual)
                            <p class="text-xs text-acento">En este paso</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif

    <h2 class="mt-6 mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500">
        Instrumentos ({{ $orden->items->count() }})
    </h2>
    <ul class="space-y-3">
        @foreach ($orden->items as $item)
            <li class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-900">{{ $item->instrumento->descripcion }}</p>
                        <p class="text-sm text-slate-600">
                            {{ trim($item->instrumento->marca.' '.$item->instrumento->modelo) ?: 'Sin marca' }}
                            @if ($item->instrumento->numero_serie) · S/N {{ $item->instrumento->numero_serie }} @endif
                            @if ($item->instrumento->tag) · TAG {{ $item->instrumento->tag }} @endif
                        </p>
                    </div>
                    <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $coloresEstado[$item->estado->value] }}">
                        {{ $item->estado->getLabel() }}
                    </span>
                </div>

                @if ($certificado = $item->calibracion?->certificado)
                    <a href="{{ route('verificacion.ver', $certificado->codigo_verificacion) }}"
                       class="mt-3 flex items-center justify-between rounded-lg bg-green-50 px-3 py-2 text-sm font-medium text-green-800 ring-1 ring-green-200 hover:bg-green-100">
                        <span>Certificado {{ $certificado->numero }} listo</span>
                        <span aria-hidden="true">Ver →</span>
                    </a>
                @endif

                @if ($fotos[$item->getKey()]->isNotEmpty())
                    <div class="mt-3 grid grid-cols-3 gap-2">
                        @foreach ($fotos[$item->getKey()] as $url)
                            <a href="{{ $url }}" target="_blank" rel="noopener">
                                <img src="{{ $url }}" alt="Foto de recepción" loading="lazy" class="aspect-square w-full rounded-lg object-cover ring-1 ring-slate-200">
                            </a>
                        @endforeach
                    </div>
                @endif

                @php($comentarios = $orden->historial->where('item_orden_id', $item->getKey())->filter(fn ($h) => filled($h->comentario)))
                @if ($comentarios->isNotEmpty())
                    <ul class="mt-3 space-y-1 border-t border-slate-100 pt-3 text-sm text-slate-600">
                        @foreach ($comentarios as $comentario)
                            <li><span class="text-xs text-slate-400">{{ $comentario->created_at->format('d/m H:i') }}</span> {{ $comentario->comentario }}</li>
                        @endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ul>

    <p class="mt-6 text-center text-sm">
        <a href="{{ route('seguimiento') }}" class="font-medium text-marca underline">Consultar otra orden</a>
    </p>
@endsection
