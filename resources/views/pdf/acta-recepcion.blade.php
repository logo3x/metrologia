@use('App\Enums\ResultadoInspeccion')
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Acta de recepción {{ $orden->codigo }}</title>
    {{--
        Registro de recepción de ítems (ISO/IEC 17025:2017, 7.4): identificación
        única de cada ítem, su estado al recibirlo, las desviaciones encontradas
        y la constancia de entrega y recibo.
    --}}
    <style>
        @page { margin: 12mm 14mm 17mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.2pt; color: #1e293b; line-height: 1.25; }
        table { width: 100%; border-collapse: collapse; }
        h2 { font-size: 8.2pt; color: #0f172a; margin: 10px 0 3px; padding: 0 0 2px; border-bottom: 1px solid #0f172a; text-transform: uppercase; letter-spacing: .6px; }
        h3 { font-size: 7.8pt; color: #0f172a; margin: 6px 0 2px; padding: 0; }
        .encabezado td { vertical-align: middle; }
        .titulo { font-size: 13pt; font-weight: bold; color: #0f172a; letter-spacing: .8px; }
        .numero { font-size: 11.5pt; font-weight: bold; letter-spacing: 1px; margin-top: 2px; }
        .laboratorio { font-size: 7pt; color: #475569; text-align: center; border-top: 0.7px solid #94a3b8; padding: 2px 0; margin-top: 4px; }
        .control td { border: 0.5px solid #94a3b8; padding: 2px 4px; text-align: center; font-size: 7.2pt; }
        .control .rotulo { display: block; font-size: 5.8pt; color: #64748b; text-transform: uppercase; letter-spacing: .3px; }
        .datos td { padding: 2px 4px; border: 0.5px solid #cbd5e1; vertical-align: top; }
        .datos .etiqueta { background: #f8fafc; width: 17%; font-weight: bold; font-size: 7.6pt; }
        .lista th { background: #f8fafc; color: #0f172a; text-align: left; padding: 3px 4px; font-size: 7.1pt; border: 0.5px solid #cbd5e1; }
        .lista td { padding: 2px 4px; border: 0.5px solid #cbd5e1; vertical-align: top; }
        .lista tr { page-break-inside: avoid; }
        .centro { text-align: center; }
        .gris { color: #64748b; }
        .pequeno { font-size: 6.8pt; }
        .bien { color: #1e293b; }
        .novedad { color: #b91c1c; font-weight: bold; }
        .instrumento { page-break-inside: avoid; }
        .fotos td { width: 25%; padding: 4px 4px 0 0; vertical-align: top; text-align: center; font-size: 6.4pt; color: #64748b; }
        .fotos img { width: 100%; border: 0.5px solid #94a3b8; }
        .declaraciones { margin: 4px 0 0; padding-left: 12px; font-size: 7.1pt; color: #334155; }
        .declaraciones li { margin-bottom: 1px; }
        .firmas { margin-top: 8px; page-break-inside: avoid; }
        .firmas > tbody > tr > td, .firmas > tr > td { width: 50%; vertical-align: top; padding: 0; }
        .firma { border: 0.5px solid #94a3b8; margin: 0 4px; }
        .firma .cabeza { background: #f8fafc; font-weight: bold; font-size: 7.4pt; padding: 2px 5px; border-bottom: 0.5px solid #94a3b8; }
        .firma .espacio { height: 42px; }
        .firma .linea { border-top: 0.7px solid #1e293b; margin: 0 10px; }
        .firma .campo td { padding: 1px 5px; font-size: 7.2pt; }
        .firma .campo .rotulo { width: 28%; color: #64748b; }
        .anulada { position: fixed; top: 92mm; left: 8mm; width: 170mm; text-align: center; font-size: 64pt; font-weight: bold; color: #64748b; opacity: .12; transform: rotate(-30deg); letter-spacing: 8px; }
        .aviso { color: #b91c1c; font-weight: bold; text-align: center; font-size: 8.6pt; margin: 6px 0 0; border: 1px solid #b91c1c; padding: 3px; }
        footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 6.6pt; color: #64748b; border-top: 0.5px solid #cbd5e1; padding-top: 2px; }
    </style>
</head>
<body>
    @php
        $conDetalle = fn ($item) => ! empty($item->checklist) || filled($item->observaciones_recepcion) || $fotos[$item->getKey()]->isNotEmpty();
        $marcas = [ResultadoInspeccion::Bien->value => '✓', ResultadoInspeccion::ConNovedad->value => '✗', ResultadoInspeccion::NoAplica->value => '—'];
    @endphp

    <footer>
        <table>
            <tr>
                <td style="width: 30%">{{ $formato['codigo_formato'] }} · versión {{ $formato['version'] }}</td>
                <td style="text-align: center">Acta de recepción N.º {{ $orden->codigo }}</td>
                <td style="width: 22%"></td>
            </tr>
        </table>
    </footer>

    @if ($orden->estaAnulada())
        <div class="anulada">ANULADA</div>
    @endif

    <table class="encabezado">
        <tr>
            <td style="width: 26%">@if ($logoMetrolab)<img src="{{ $logoMetrolab }}" style="height: 46px">@endif</td>
            <td style="width: 48%; text-align: center">
                <div class="titulo">ACTA DE RECEPCIÓN DE ÍTEMS</div>
                <div class="numero">N.º {{ $orden->codigo }}</div>
            </td>
            <td style="width: 26%; text-align: right">@if ($logoProtexa)<img src="{{ $logoProtexa }}" style="height: 22px">@endif</td>
        </tr>
    </table>
    <div class="laboratorio">
        <strong>{{ $laboratorio['nombre'] }}</strong>
        @if ($laboratorio['nit']) · NIT {{ $laboratorio['nit'] }} @endif
        · {{ $laboratorio['direccion'] }}
        @if ($laboratorio['telefono']) · Tel. {{ $laboratorio['telefono'] }} @endif
        @if ($laboratorio['correo']) · {{ $laboratorio['correo'] }} @endif
    </div>

    <table class="control" style="margin-top: 4px">
        <tr>
            <td><span class="rotulo">Código del formato</span>{{ $formato['codigo_formato'] }}</td>
            <td><span class="rotulo">Versión</span>{{ $formato['version'] }}</td>
            <td><span class="rotulo">Fecha de recepción</span>{{ $orden->recibido_at->format('d/m/Y H:i') }}</td>
            <td><span class="rotulo">Tipo de servicio</span>{{ $orden->en_sitio ? 'En sitio (campo)' : 'En laboratorio' }}</td>
            <td><span class="rotulo">Ítems recibidos</span>{{ $orden->items->count() }}</td>
        </tr>
    </table>

    @if ($orden->estaAnulada())
        <p class="aviso">ORDEN ANULADA — {{ $orden->motivo_anulacion }}</p>
    @endif

    <h2>1. Cliente y entrega</h2>
    <table class="datos">
        <tr>
            <td class="etiqueta">Cliente</td>
            <td style="width: 33%">{{ $orden->cliente->nombre }}</td>
            <td class="etiqueta">Identificación</td>
            <td>{{ $orden->cliente->documentoFormateado() ?? '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Contacto</td>
            <td>{{ $orden->contacto?->nombre ?? '—' }}@if ($orden->contacto?->email)<br><span class="gris">{{ $orden->contacto->email }}</span>@endif</td>
            <td class="etiqueta">Contrato / campo</td>
            <td>{{ $orden->contrato ? $orden->contrato->codigo.' · '.$orden->contrato->nombre : '—' }}@if ($orden->campo)<br><span class="gris">{{ $orden->campo->nombre }}</span>@endif</td>
        </tr>
        <tr>
            <td class="etiqueta">Entregado por</td>
            <td>{{ $orden->entregado_por ?? '—' }}@if ($orden->documento_entregado_por) · CC {{ $orden->documento_entregado_por }}@endif</td>
            <td class="etiqueta">Recibido por</td>
            <td>{{ $orden->recibidoPor?->name ?? '—' }}</td>
        </tr>
        @if ($orden->observaciones)
            <tr><td class="etiqueta">Observaciones</td><td colspan="3">{{ $orden->observaciones }}</td></tr>
        @endif
    </table>

    <h2>2. Ítems recibidos</h2>
    <table class="lista">
        <tr>
            <th style="width: 4%" class="centro">#</th>
            <th style="width: 24%">Instrumento / magnitud</th>
            <th style="width: 17%">Marca / modelo</th>
            <th style="width: 14%">N.º de serie</th>
            <th style="width: 10%">TAG</th>
            <th style="width: 15%">Intervalo / resolución</th>
            <th>Accesorios</th>
        </tr>
        @foreach ($orden->items as $numero => $item)
            <tr>
                <td class="centro">{{ $numero + 1 }}</td>
                <td><strong>{{ $item->instrumento->descripcion }}</strong><br><span class="gris pequeno">{{ $item->instrumento->magnitud->nombre }}</span></td>
                <td>{{ trim($item->instrumento->marca.' '.$item->instrumento->modelo) ?: '—' }}</td>
                <td>{{ $item->instrumento->numero_serie ?? '—' }}</td>
                <td>{{ $item->instrumento->tag ?? '—' }}</td>
                <td>{{ $item->instrumento->rango ?? '—' }} / {{ $item->instrumento->resolucion ?? '—' }}</td>
                <td>{{ $item->accesorios ?: 'Ninguno' }}</td>
            </tr>
        @endforeach
    </table>

    @if ($orden->items->contains($conDetalle))
        <h2>3. Inspección visual de recepción</h2>
        @foreach ($orden->items as $numero => $item)
            @continue(! $conDetalle($item))
            <div class="instrumento">
                <h3>Ítem {{ $numero + 1 }} · {{ $item->instrumento->descripcion }}@if ($item->instrumento->tag) · TAG {{ $item->instrumento->tag }}@endif</h3>

                @if (! empty($item->checklist))
                    <table class="lista">
                        <tr><th style="width: 42%">Punto de inspección</th><th style="width: 16%">Resultado</th><th>Observación</th></tr>
                        @foreach ($item->checklist as $linea)
                            <tr>
                                <td>{{ $linea['punto'] }}</td>
                                <td class="{{ $linea['resultado'] === 'novedad' ? 'novedad' : ($linea['resultado'] === 'bien' ? 'bien' : 'gris') }}">
                                    {{ $marcas[$linea['resultado']] ?? '' }} {{ ResultadoInspeccion::from($linea['resultado'])->getLabel() }}
                                </td>
                                <td>{{ $linea['nota'] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif

                @if ($item->observaciones_recepcion)
                    <p style="margin: 3px 0 0"><strong>Novedades al recibirlo:</strong> {{ $item->observaciones_recepcion }}</p>
                @endif

                @if ($fotos[$item->getKey()]->isNotEmpty())
                    <table class="fotos">
                        @foreach ($fotos[$item->getKey()]->chunk(4) as $fila)
                            <tr>
                                @foreach ($fila as $indice => $foto)
                                    <td><img src="{{ $foto }}"><br>Foto {{ $indice + 1 }}</td>
                                @endforeach
                                @for ($vacia = $fila->count(); $vacia < 4; $vacia++)<td></td>@endfor
                            </tr>
                        @endforeach
                    </table>
                @endif
            </div>
        @endforeach
    @endif

    <h2>{{ $orden->items->contains($conDetalle) ? '4' : '3' }}. Declaraciones</h2>
    <ul class="declaraciones">
        <li>El laboratorio recibe los ítems descritos en el estado registrado en esta acta. La inspección es visual y no constituye una evaluación metrológica.</li>
        <li>Cada ítem se identifica con el número de esta orden y su número de ítem durante toda su permanencia en el laboratorio.</li>
        <li>Si un ítem presenta novedades que impidan o condicionen la calibración, el laboratorio consultará al cliente antes de continuar.</li>
        <li>La información y los resultados del cliente se tratan como confidenciales.</li>
        <li>El estado del servicio puede consultarse en {{ $seguimiento }}.</li>
    </ul>

    <table class="firmas">
        <tr>
            <td>
                <div class="firma">
                    <div class="cabeza">Entrega (cliente)</div>
                    <div class="espacio"></div>
                    <div class="linea"></div>
                    <table class="campo">
                        <tr><td class="rotulo">Nombre</td><td>{{ $orden->entregado_por ?? '' }}</td></tr>
                        <tr><td class="rotulo">Documento</td><td>{{ $orden->documento_entregado_por ? 'CC '.$orden->documento_entregado_por : '' }}</td></tr>
                        <tr><td class="rotulo">Fecha</td><td>{{ $orden->recibido_at->format('d/m/Y') }}</td></tr>
                    </table>
                </div>
            </td>
            <td>
                <div class="firma">
                    <div class="cabeza">Recibe (laboratorio)</div>
                    <div class="espacio"></div>
                    <div class="linea"></div>
                    <table class="campo">
                        <tr><td class="rotulo">Nombre</td><td>{{ $orden->recibidoPor?->name ?? '' }}</td></tr>
                        <tr><td class="rotulo">Cargo</td><td>Recepción de ítems</td></tr>
                        <tr><td class="rotulo">Fecha</td><td>{{ $orden->recibido_at->format('d/m/Y') }}</td></tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
