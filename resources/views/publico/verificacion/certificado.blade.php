@extends('publico.layout')

@section('titulo', 'Certificado '.$certificado->numero)

@use('App\Enums\VigenciaCalibracion')

@section('contenido')
    @php
        $titulo = match ($vigencia) {
            VigenciaCalibracion::Anulada => 'ANULADO',
            VigenciaCalibracion::Vencida => 'VENCIDO',
            VigenciaCalibracion::PorVencer => 'VIGENTE · POR VENCER',
            default => 'VIGENTE',
        };
        $fondo = match ($vigencia) {
            VigenciaCalibracion::Anulada => 'bg-red-700',
            VigenciaCalibracion::Vencida => 'bg-amber-600',
            VigenciaCalibracion::PorVencer => 'bg-amber-500',
            default => 'bg-green-700',
        };
        $icono = match ($vigencia) {
            VigenciaCalibracion::Anulada => '✕',
            VigenciaCalibracion::Vencida => '!',
            default => '✓',
        };
        $instrumento = $certificado->instrumento;
    @endphp

    <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
        <div class="{{ $fondo }} px-6 py-6 text-center text-white">
            <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-white/20 text-3xl font-bold" aria-hidden="true">{{ $icono }}</div>
            <p class="mt-2 text-2xl font-extrabold tracking-wide">{{ $titulo }}</p>
            <p class="mt-1 text-sm opacity-90">Certificado auténtico emitido por el laboratorio</p>
        </div>

        <div class="space-y-5 p-6">
            @if ($certificado->estaAnulado())
                <div class="rounded-lg bg-red-50 p-3 text-sm text-red-800 ring-1 ring-red-200" role="alert">
                    Este certificado fue anulado el {{ $certificado->anulado_at?->format('d/m/Y') }} y no tiene validez.
                    @if ($certificado->reemplazadoPor)
                        Lo reemplaza el
                        <a href="{{ route('verificacion.ver', $certificado->reemplazadoPor->codigo_verificacion) }}" class="font-semibold underline">{{ $certificado->reemplazadoPor->numero }}</a>.
                    @endif
                </div>
            @elseif ($vigencia === VigenciaCalibracion::Vencida)
                <div class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200" role="alert">
                    La fecha sugerida de próxima calibración ({{ $certificado->vigente_hasta->format('d/m/Y') }}) ya pasó. El equipo debería recalibrarse.
                </div>
            @endif

            <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                <div class="col-span-2">
                    <dt class="text-slate-500">Certificado</dt>
                    <dd class="font-mono text-lg font-semibold">{{ $certificado->numero }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Fecha de calibración</dt>
                    <dd class="font-medium">{{ $certificado->fecha_calibracion->format('d/m/Y') }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Próxima calibración</dt>
                    <dd class="font-medium">{{ $certificado->vigente_hasta?->format('d/m/Y') ?? 'Sin fecha sugerida' }}</dd>
                </div>
                <div class="col-span-2">
                    <dt class="text-slate-500">Cliente</dt>
                    <dd class="font-medium">{{ $certificado->cliente?->nombre }}</dd>
                </div>
            </dl>

            <div class="rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
                <p class="text-xs font-semibold uppercase tracking-wide text-marca">Compare con el equipo</p>
                <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    <div class="col-span-2">
                        <dt class="text-slate-500">Equipo</dt>
                        <dd class="font-medium">{{ $instrumento?->descripcion }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Marca</dt>
                        <dd class="font-medium">{{ $instrumento?->marca ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Modelo</dt>
                        <dd class="font-medium">{{ $instrumento?->modelo ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Número de serie</dt>
                        <dd class="font-mono font-semibold">{{ $instrumento?->numero_serie ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">TAG</dt>
                        <dd class="font-mono font-semibold">{{ $instrumento?->tag ?? '—' }}</dd>
                    </div>
                </dl>
                <p class="mt-2 text-xs text-slate-500">Si estos datos no coinciden con el equipo que tiene la etiqueta, la etiqueta no le corresponde.</p>
            </div>

            @unless ($certificado->estaAnulado())
                <a href="{{ route('verificacion.pdf', $certificado->codigo_verificacion) }}" target="_blank" rel="noopener"
                   class="block w-full rounded-lg bg-marca px-4 py-3 text-center font-semibold text-white hover:bg-marca-oscuro">
                    Ver el certificado (PDF)
                </a>
            @endunless

            <div class="text-xs text-slate-500">
                <p>Firmado electrónicamente por {{ $certificado->firmante?->name }} el {{ $certificado->emitido_at->format('d/m/Y H:i') }}.</p>
                <p class="mt-1 break-all">Huella SHA-256 del archivo original: <span class="font-mono">{{ $certificado->hash_sha256 }}</span></p>
            </div>
        </div>
    </div>

    <p class="mt-4 text-center text-sm">
        <a href="{{ route('verificacion') }}" class="font-medium text-marca underline">Verificar otro código</a>
    </p>
@endsection
