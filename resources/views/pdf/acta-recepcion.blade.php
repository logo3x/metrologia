<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Acta de recepción {{ $orden->codigo }}</title>
    <style>
        @page { margin: 18mm 15mm 20mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #1e293b; }
        h1 { font-size: 14pt; color: #0B4A8B; margin: 0; }
        h2 { font-size: 10.5pt; color: #0B4A8B; margin: 14px 0 6px; border-bottom: 1.5px solid #F08A1F; padding-bottom: 2px; }
        table { width: 100%; border-collapse: collapse; }
        .encabezado td { vertical-align: middle; }
        .datos td { padding: 3px 4px; border: 0.5px solid #cbd5e1; }
        .datos .etiqueta { background: #f1f5f9; width: 22%; font-weight: bold; }
        .lista th { background: #0B4A8B; color: #fff; text-align: left; padding: 4px; font-size: 8.5pt; }
        .lista td { padding: 3px 4px; border-bottom: 0.5px solid #e2e8f0; }
        .novedad { color: #b91c1c; font-weight: bold; }
        .bien { color: #15803d; }
        .gris { color: #64748b; }
        .codigo { font-size: 13pt; font-weight: bold; letter-spacing: 1px; }
        .instrumento { page-break-inside: avoid; margin-bottom: 8px; }
        .fotos img { width: 30%; margin: 4px 1.5% 0 0; border: 0.5px solid #cbd5e1; }
        .firmas td { width: 50%; padding: 40px 20px 0; text-align: center; }
        .firmas .linea { border-top: 0.7px solid #1e293b; padding-top: 3px; }
        footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7pt; color: #64748b; text-align: center; }
    </style>
</head>
<body>
    <footer>Acta de recepción {{ $orden->codigo }} · generada el {{ now()->format('d/m/Y H:i') }} · Seguimiento: {{ \App\Services\EnlacesCortos\EnlacesCortos::seguimiento($orden->codigo) }}</footer>

    <table class="encabezado">
        <tr>
            <td style="width: 25%">@if ($logoProtexa)<img src="{{ $logoProtexa }}" style="height: 34px">@endif</td>
            <td style="width: 50%; text-align: center">
                <h1>Acta de recepción de instrumentos</h1>
                <div class="codigo">{{ $orden->codigo }}</div>
            </td>
            <td style="width: 25%; text-align: right">@if ($logoConfipetrol)<img src="{{ $logoConfipetrol }}" style="height: 34px">@endif</td>
        </tr>
    </table>

    @if ($orden->estaAnulada())
        <p class="novedad" style="text-align: center; font-size: 11pt">ORDEN ANULADA: {{ $orden->motivo_anulacion }}</p>
    @endif

    <h2>Datos de la entrega</h2>
    <table class="datos">
        <tr>
            <td class="etiqueta">Cliente</td>
            <td>{{ $orden->cliente->nombre }} @if ($orden->cliente->documentoFormateado()) ({{ $orden->cliente->documentoFormateado() }}) @endif</td>
            <td class="etiqueta">Fecha y hora</td>
            <td>{{ $orden->recibido_at->format('d/m/Y H:i') }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Contacto</td>
            <td>{{ $orden->contacto?->nombre ?? '—' }} @if ($orden->contacto?->email) · {{ $orden->contacto->email }} @endif</td>
            <td class="etiqueta">Recibió</td>
            <td>{{ $orden->recibidoPor?->name ?? '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Contrato / campo</td>
            <td>{{ $orden->contrato ? $orden->contrato->codigo.' · '.$orden->contrato->nombre : '—' }} @if ($orden->campo) / {{ $orden->campo->nombre }} @endif</td>
            <td class="etiqueta">Entregó</td>
            <td>{{ $orden->entregado_por ?? '—' }} @if ($orden->documento_entregado_por) (CC {{ $orden->documento_entregado_por }}) @endif</td>
        </tr>
        <tr>
            <td class="etiqueta">Servicio</td>
            <td>{{ $orden->en_sitio ? 'En sitio (campo)' : 'En laboratorio' }}</td>
            <td class="etiqueta">Instrumentos</td>
            <td>{{ $orden->items->count() }}</td>
        </tr>
        @if ($orden->observaciones)
            <tr><td class="etiqueta">Observaciones</td><td colspan="3">{{ $orden->observaciones }}</td></tr>
        @endif
    </table>

    <h2>Instrumentos recibidos</h2>
    @foreach ($orden->items as $numero => $item)
        <div class="instrumento">
            <table class="datos">
                <tr>
                    <td class="etiqueta">{{ $numero + 1 }}. Instrumento</td>
                    <td colspan="3"><strong>{{ $item->instrumento->descripcion }}</strong> · {{ $item->instrumento->magnitud->nombre }}</td>
                </tr>
                <tr>
                    <td class="etiqueta">Marca / modelo</td>
                    <td>{{ trim($item->instrumento->marca.' '.$item->instrumento->modelo) ?: '—' }}</td>
                    <td class="etiqueta">Serie / TAG</td>
                    <td>{{ $item->instrumento->numero_serie ?? '—' }} / {{ $item->instrumento->tag ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="etiqueta">Rango / resolución</td>
                    <td>{{ $item->instrumento->rango ?? '—' }} / {{ $item->instrumento->resolucion ?? '—' }}</td>
                    <td class="etiqueta">Accesorios</td>
                    <td>{{ $item->accesorios ?? 'Ninguno' }}</td>
                </tr>
            </table>

            @if (! empty($item->checklist))
                <table class="lista" style="margin-top: 4px">
                    <tr><th style="width: 40%">Inspección visual</th><th style="width: 18%">Resultado</th><th>Nota</th></tr>
                    @foreach ($item->checklist as $linea)
                        <tr>
                            <td>{{ $linea['punto'] }}</td>
                            <td class="{{ $linea['resultado'] === 'novedad' ? 'novedad' : ($linea['resultado'] === 'bien' ? 'bien' : 'gris') }}">
                                {{ \App\Enums\ResultadoInspeccion::from($linea['resultado'])->getLabel() }}
                            </td>
                            <td>{{ $linea['nota'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif

            @if ($item->observaciones_recepcion)
                <p style="margin: 4px 0"><strong>Novedades:</strong> {{ $item->observaciones_recepcion }}</p>
            @endif

            @if ($fotos[$item->getKey()]->isNotEmpty())
                <div class="fotos">
                    @foreach ($fotos[$item->getKey()] as $foto)<img src="{{ $foto }}">@endforeach
                </div>
            @endif
        </div>
    @endforeach

    <table class="firmas">
        <tr>
            <td><div class="linea">Entrega: {{ $orden->entregado_por ?? '' }}</div></td>
            <td><div class="linea">Recibe: {{ $orden->recibidoPor?->name ?? '' }}</div></td>
        </tr>
    </table>
</body>
</html>
