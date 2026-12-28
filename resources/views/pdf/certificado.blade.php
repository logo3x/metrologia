@use('App\Services\Calibraciones\HojaDeCalculo')
@use('App\Support\Numero')
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Certificado de calibración {{ $certificado->numero }}</title>
    {{--
        Certificado de calibración según ISO/IEC 17025:2017, 7.8.2 y 7.8.4:
        identificación única en cada página, laboratorio, cliente, método,
        ítem y su estado, fechas de recepción, calibración y emisión,
        resultados con unidades e incertidumbre, condiciones, trazabilidad,
        regla de decisión (si se declara conformidad) y quién autoriza.
    --}}
    <style>
        @page { margin: 12mm 14mm 17mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.2pt; color: #1e293b; line-height: 1.25; }
        table { width: 100%; border-collapse: collapse; }
        h2 { font-size: 8.4pt; color: #fff; background: #0B4A8B; margin: 6px 0 0; padding: 2px 5px; text-transform: uppercase; letter-spacing: .4px; }
        .encabezado td { vertical-align: middle; }
        .titulo { font-size: 13.5pt; font-weight: bold; color: #0B4A8B; letter-spacing: .5px; }
        .numero { font-size: 12pt; font-weight: bold; letter-spacing: 1px; margin-top: 2px; }
        .laboratorio { font-size: 7pt; color: #475569; text-align: center; border-top: 1.5px solid #F08A1F; border-bottom: 0.5px solid #cbd5e1; padding: 2px 0; margin-top: 4px; }
        .onac { border: 1.2px solid #0f172a; text-align: center; padding: 3px; font-size: 6.6pt; line-height: 1.2; }
        .onac strong { font-size: 9pt; letter-spacing: 1px; }
        .datos td { padding: 2px 4px; border: 0.5px solid #cbd5e1; vertical-align: top; }
        .datos .etiqueta { background: #f1f5f9; width: 19%; font-weight: bold; font-size: 7.6pt; }
        .lista th { background: #e2e8f0; color: #0f172a; text-align: left; padding: 3px 4px; font-size: 7.3pt; border-bottom: 1px solid #94a3b8; }
        .lista td { padding: 2px 4px; border-bottom: 0.5px solid #e2e8f0; }
        .lista tr { page-break-inside: avoid; }
        .num { text-align: right; font-family: DejaVu Sans Mono, monospace; white-space: nowrap; }
        .gris { color: #64748b; }
        .pequeno { font-size: 6.8pt; }
        .resultado { padding: 4px 6px; border: 1px solid; font-weight: bold; margin-top: 5px; }
        .conforme { color: #15803d; border-color: #15803d; background: #f0fdf4; }
        .no_conforme { color: #b91c1c; border-color: #b91c1c; background: #fef2f2; }
        .no_aplica { color: #334155; border-color: #94a3b8; background: #f8fafc; }
        .zona_guarda { color: #b45309; }
        .cierre .firma { width: 29%; text-align: center; padding: 0 8px; font-size: 7.2pt; vertical-align: top; }
        .cierre .espacio { height: 30px; vertical-align: bottom; }
        .cierre .linea { padding-top: 2px; border-top: 0.7px solid #1e293b; }
        .cierre .verificacion { width: 42%; border: 1px solid #0B4A8B; padding: 4px 6px; font-size: 7.4pt; vertical-align: middle; }
        .codigo { font-size: 11.5pt; font-weight: bold; letter-spacing: 2px; color: #0B4A8B; }
        .notas { font-size: 6.6pt; color: #475569; margin: 5px 0 0; padding-left: 11px; }
        .notas li { margin-bottom: 0; }
        .aviso { color: #b91c1c; font-weight: bold; text-align: center; font-size: 8.6pt; margin: 5px 0 0; }
        footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 6.6pt; color: #64748b; border-top: 0.5px solid #cbd5e1; padding-top: 2px; }
    </style>
</head>
<body>
    @php
        $unidad = $calibracion->unidad;
        $conUnidad = fn (string $texto) => $unidad ? "{$texto} ({$unidad})" : $texto;
        $puntos = $calibracion->puntos ?? [];
        $conDescenso = collect($puntos)->contains(fn ($p) => ! empty($p['lecturas_descenso']));
        $conConformidad = $calibracion->emp !== null && collect($puntos)->contains(fn ($p) => ($p['conformidad'] ?? null) !== null);
        $novedades = $calibracion->item->novedades();
    @endphp

    <footer>
        <table>
            <tr>
                <td style="width: 38%">{{ $formato['codigo_formato'] }} · versión {{ $formato['version'] }}</td>
                <td style="text-align: center">Certificado {{ $certificado->numero }} · {{ $certificado->codigo_verificacion }}</td>
                <td style="width: 22%"></td>
            </tr>
        </table>
    </footer>

    <table class="encabezado">
        <tr>
            <td style="width: 22%">@if ($logoProtexa)<img src="{{ $logoProtexa }}" style="height: 32px">@endif</td>
            <td style="width: 52%; text-align: center">
                <div class="titulo">CERTIFICADO DE CALIBRACIÓN</div>
                <div class="numero">N.º {{ $certificado->numero }}</div>
            </td>
            <td style="width: 26%; text-align: right">
                @if ($acreditacion['acreditado'])
                    @if ($acreditacion['simbolo'])
                        <img src="{{ $acreditacion['simbolo'] }}" style="height: 46px">
                    @else
                        <div class="onac">
                            <strong>ONAC</strong><br>
                            ACREDITADO<br>
                            {{ $acreditacion['norma'] }}<br>
                            {{ $acreditacion['numero'] }}
                        </div>
                    @endif
                @elseif ($logoConfipetrol)
                    <img src="{{ $logoConfipetrol }}" style="height: 32px">
                @endif
            </td>
        </tr>
    </table>
    <div class="laboratorio">
        <strong>{{ $laboratorio['nombre'] }}</strong> · {{ $laboratorio['direccion'] }}
        @if ($laboratorio['telefono']) · Tel. {{ $laboratorio['telefono'] }} @endif
        @if ($laboratorio['correo']) · {{ $laboratorio['correo'] }} @endif
    </div>

    @if ($reemplaza)
        <p class="aviso">Este certificado reemplaza y anula al N.º {{ $reemplaza->numero }}.</p>
    @endif

    <h2>1. Cliente</h2>
    <table class="datos">
        <tr>
            <td class="etiqueta">Nombre</td>
            <td>{{ $orden->cliente->nombre }}</td>
            <td class="etiqueta">Identificación</td>
            <td>{{ $orden->cliente->documentoFormateado() ?? '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Dirección</td>
            <td>{{ collect([$orden->cliente->direccion, $orden->cliente->ciudad])->filter()->implode(' · ') ?: '—' }}</td>
            <td class="etiqueta">Solicitud (OT)</td>
            <td>{{ $orden->codigo }}{{ $orden->contacto ? ' · '.$orden->contacto->nombre : '' }}</td>
        </tr>
    </table>

    <h2>2. Ítem calibrado</h2>
    <table class="datos">
        <tr>
            <td class="etiqueta">Instrumento</td>
            <td>{{ $instrumento->descripcion }}</td>
            <td class="etiqueta">Magnitud</td>
            <td>{{ $instrumento->magnitud?->nombre ?? '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Marca / modelo</td>
            <td>{{ trim($instrumento->marca.' '.$instrumento->modelo) ?: '—' }}</td>
            <td class="etiqueta">Número de serie</td>
            <td>{{ $instrumento->numero_serie ?? '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Identificación (TAG)</td>
            <td>{{ $instrumento->tag ?? '—' }}</td>
            <td class="etiqueta">Intervalo / resolución</td>
            <td>{{ $instrumento->rango ?? '—' }} / {{ $instrumento->resolucion ?? ($calibracion->resolucion !== null ? Numero::formato($calibracion->resolucion).' '.$unidad : '—') }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Estado al recibirlo</td>
            <td colspan="3">{{ $novedades === [] ? 'Sin novedades en la inspección de recepción.' : 'Novedades: '.implode(', ', $novedades).'.' }}</td>
        </tr>
    </table>

    <h2>3. Calibración</h2>
    <table class="datos">
        <tr>
            <td class="etiqueta">Fecha de recepción</td>
            <td>{{ $orden->recibido_at?->format('d/m/Y') ?? '—' }}</td>
            <td class="etiqueta">Fecha de calibración</td>
            <td>{{ $certificado->fecha_calibracion->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Fecha de emisión</td>
            <td>{{ $certificado->emitido_at->format('d/m/Y') }}</td>
            <td class="etiqueta">Lugar</td>
            <td>{{ $orden->en_sitio ? 'En sitio, instalaciones del cliente' : 'Instalaciones del laboratorio' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Método</td>
            <td>{{ $calibracion->procedimiento ?? '—' }}</td>
            <td class="etiqueta">Condiciones ambientales</td>
            <td>
                {{ $calibracion->temperatura_ambiente !== null ? Numero::formato($calibracion->temperatura_ambiente, 1).' °C' : '—' }}
                · HR {{ $calibracion->humedad_relativa !== null ? Numero::formato($calibracion->humedad_relativa, 1).' %' : '—' }}
            </td>
        </tr>
        @if ($certificado->vigente_hasta)
            <tr>
                <td class="etiqueta">Próxima calibración</td>
                <td colspan="3">{{ $certificado->vigente_hasta->format('d/m/Y') }} <span class="gris">(a solicitud del cliente)</span></td>
            </tr>
        @endif
    </table>

    <h2>4. Trazabilidad metrológica</h2>
    <table class="lista">
        <thead>
            <tr><th>Código</th><th>Patrón</th><th>Serie</th><th>Certificado</th><th>Calibrado por</th><th>Vence</th></tr>
        </thead>
        <tbody>
            @forelse ($calibracion->patrones as $patron)
                <tr>
                    <td>{{ $patron->codigo }}</td>
                    <td>{{ $patron->nombre }}</td>
                    <td>{{ $patron->numero_serie ?? '—' }}</td>
                    <td>{{ $patron->pivot->numero_certificado ?? '—' }}</td>
                    <td>{{ $patron->laboratorio_calibrador ?? '—' }}</td>
                    <td>{{ $patron->pivot->vencimiento_al_usarlo ? \Illuminate\Support\Carbon::parse($patron->pivot->vencimiento_al_usarlo)->format('d/m/Y') : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="gris">—</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="gris pequeno" style="margin: 2px 0 0">Los patrones están calibrados por laboratorios que aseguran la trazabilidad de sus resultados al Sistema Internacional de Unidades (SI).</p>

    <h2>5. Resultados</h2>
    @if ($puntos !== [])
        <table class="lista">
            <thead>
                <tr>
                    <th>#</th>
                    <th class="num">{{ $conUnidad('Valor de referencia') }}</th>
                    <th class="num">{{ $conUnidad('Indicación del instrumento') }}</th>
                    <th class="num">{{ $conUnidad('Error') }}</th>
                    @if ($conDescenso)<th class="num">{{ $conUnidad('Histéresis') }}</th>@endif
                    <th class="num">{{ $conUnidad('U') }}</th>
                    <th class="num">k</th>
                    @if ($conConformidad)<th>Conformidad</th>@endif
                </tr>
            </thead>
            <tbody>
                @foreach ($puntos as $numero => $punto)
                    {{-- Indicación, error e histéresis con los decimales de su U. --}}
                    @php($decimales = Numero::decimalesDe($punto['incertidumbre'] ?? null) ?? 6)
                    <tr>
                        <td>{{ $numero + 1 }}</td>
                        <td class="num">{{ Numero::formato($punto['referencia'] ?? null) }}</td>
                        <td class="num">{{ Numero::formato($punto['promedio'] ?? null, $decimales) }}</td>
                        <td class="num">{{ Numero::conSigno($punto['error'] ?? null, $decimales) }}</td>
                        @if ($conDescenso)<td class="num">{{ Numero::formato($punto['histeresis'] ?? null, $decimales) }}</td>@endif
                        <td class="num">{{ ($punto['incertidumbre'] ?? null) !== null ? '± '.Numero::formato($punto['incertidumbre']) : '—' }}</td>
                        <td class="num">{{ Numero::formato($punto['k'] ?? null, 2) }}</td>
                        @if ($conConformidad)
                            <td class="{{ $punto['conformidad'] ?? '' }}">{{ HojaDeCalculo::etiquetaConformidad($punto['conformidad'] ?? null) ?? '—' }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="gris pequeno" style="margin: 3px 0 0">
            Error = indicación − referencia{{ $conDescenso ? ' (indicación: promedio de ascenso y descenso)' : '' }}.
            U es la incertidumbre expandida, estimada según la GUM (JCGM 100:2008): incertidumbre estándar combinada por el factor de cobertura k, para un nivel de confianza de aproximadamente 95 %.
        </p>
    @else
        <p>Los resultados detallados constan en la hoja de cálculo de la calibración, archivada en el laboratorio.</p>
    @endif

    @if ($calibracion->resultado)
        <div class="resultado {{ $calibracion->resultado->value }}">Declaración de conformidad: {{ $calibracion->resultado->getLabel() }}</div>
        @if ($calibracion->emp !== null)
            <p class="pequeno" style="margin: 2px 0 0">
                Especificación: EMP ± {{ Numero::formato($calibracion->emp) }} {{ $unidad }}. Regla de decisión: aceptación con banda de guarda w = U
                (ILAC-G8:09/2019); un punto es conforme si |error| + U ≤ EMP (riesgo de falsa aceptación &lt; 2,5 %).
                @if (collect($puntos)->contains(fn ($p) => ($p['conformidad'] ?? null) === HojaDeCalculo::ZONA_DE_GUARDA))
                    En «zona de guarda» el error está dentro del EMP pero no su incertidumbre, y no se declara conforme.
                @endif
            </p>
        @endif
    @endif

    @if ($calibracion->observaciones)
        <p style="margin: 5px 0 0"><strong>Observaciones:</strong> {{ $calibracion->observaciones }}</p>
    @endif

    <ul class="notas">
        <li>Los resultados se refieren únicamente al ítem calibrado, en las condiciones y la fecha de la calibración.</li>
        <li>Este certificado no debe reproducirse parcialmente sin la aprobación escrita del laboratorio.</li>
        <li>El laboratorio no recomienda intervalos de calibración; la próxima fecha, si aparece, la solicitó el cliente.</li>
        @if ($acreditacion['acreditado'])
            <li>Calibración incluida en el alcance de acreditación ONAC N.º {{ $acreditacion['numero'] }} bajo la norma {{ $acreditacion['norma'] }}.</li>
        @elseif ($acreditacion['numero'])
            <li>Esta calibración no está incluida en el alcance de la acreditación ONAC del laboratorio.</li>
        @endif
    </ul>

    <table class="cierre" style="margin-top: 6px; page-break-inside: avoid">
        <tr>
            <td class="firma espacio"></td>
            <td class="firma espacio">@if ($firma)<img src="{{ $firma }}" style="max-height: 32px; max-width: 150px">@endif</td>
            <td class="verificacion" rowspan="2">
                <table>
                    <tr>
                        <td style="width: 56px; padding: 0"><img src="{{ $qr }}" style="width: 52px; height: 52px"></td>
                        <td style="padding: 0 0 0 4px">
                            <strong>Verifique este certificado</strong><br>
                            en <strong>{{ $urlCorta }}</strong> con el código
                            <div class="codigo">{{ $certificado->codigo_verificacion }}</div>
                        </td>
                    </tr>
                </table>
                <div class="gris" style="font-size: 6.1pt; margin-top: 2px">Estado actual y huella SHA-256 del original. Firma electrónica (Ley 527 de 1999, Decreto 2364 de 2012).</div>
            </td>
        </tr>
        <tr>
            <td class="firma">
                <div class="linea">
                    {{ $calibracion->metrologo?->name }}<br>
                    <span class="gris">Metrólogo · realizó la calibración</span>
                </div>
            </td>
            <td class="firma">
                <div class="linea">
                    {{ $firmante->name }}<br>
                    <span class="gris">Director técnico · firma electrónica<br>{{ $certificado->emitido_at->format('d/m/Y H:i') }}</span>
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
