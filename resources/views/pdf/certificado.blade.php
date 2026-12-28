<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Certificado de calibración {{ $certificado->numero }}</title>
    <style>
        @page { margin: 13mm 15mm 18mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.6pt; color: #1e293b; }
        h1 { font-size: 14pt; color: #0057A8; margin: 0; }
        h2 { font-size: 9.6pt; color: #0057A8; margin: 10px 0 4px; border-bottom: 1.5px solid #F78A1E; padding-bottom: 2px; text-transform: uppercase; letter-spacing: .4px; }
        table { width: 100%; border-collapse: collapse; }
        .encabezado td { vertical-align: middle; }
        .numero { font-size: 12.5pt; font-weight: bold; letter-spacing: 1px; }
        .datos td { padding: 3px 4px; border: 0.5px solid #cbd5e1; vertical-align: top; }
        .datos .etiqueta { background: #f1f5f9; width: 21%; font-weight: bold; }
        .lista th { background: #0057A8; color: #fff; text-align: left; padding: 4px; font-size: 7.8pt; }
        .lista td { padding: 3px 4px; border-bottom: 0.5px solid #e2e8f0; }
        .lista tr { page-break-inside: avoid; }
        .num { text-align: right; font-family: DejaVu Sans Mono, monospace; }
        .gris { color: #64748b; }
        .resultado { padding: 6px 8px; border: 1px solid; font-weight: bold; margin-top: 6px; }
        .conforme { color: #15803d; border-color: #15803d; background: #f0fdf4; }
        .no_conforme { color: #b91c1c; border-color: #b91c1c; background: #fef2f2; }
        .no_aplica { color: #334155; border-color: #94a3b8; background: #f8fafc; }
        .firmas td { width: 50%; vertical-align: bottom; text-align: center; padding: 0 18px; }
        .firmas .linea { border-top: 0.7px solid #1e293b; padding-top: 3px; vertical-align: top; }
        .verificacion { margin-top: 10px; border: 1px solid #0057A8; }
        .verificacion td { vertical-align: middle; padding: 6px 8px; }
        .codigo { font-size: 13pt; font-weight: bold; letter-spacing: 2px; color: #0057A8; }
        .notas { font-size: 7pt; color: #475569; margin: 8px 0 0; }
        .aviso { color: #b91c1c; font-weight: bold; text-align: center; font-size: 9pt; margin: 6px 0; }
        footer { position: fixed; bottom: -11mm; left: 0; right: 0; font-size: 6.8pt; color: #64748b; }
    </style>
</head>
<body>
    <footer>
        <table>
            <tr>
                <td>{{ $certificado->numero }} · Verificación: {{ $urlCorta }} · {{ $certificado->codigo_verificacion }}</td>
                <td style="text-align: center">Formato de demostración</td>
                <td style="width: 22%"></td>
            </tr>
        </table>
    </footer>

    <table class="encabezado">
        <tr>
            <td style="width: 24%">@if ($logoProtexa)<img src="{{ $logoProtexa }}" style="height: 34px">@endif</td>
            <td style="width: 52%; text-align: center">
                <h1>Certificado de calibración</h1>
                <div class="numero">{{ $certificado->numero }}</div>
                <div class="gris">Emitido el {{ $certificado->emitido_at->format('d/m/Y') }}</div>
            </td>
            <td style="width: 24%; text-align: right">@if ($logoConfipetrol)<img src="{{ $logoConfipetrol }}" style="height: 34px">@endif</td>
        </tr>
    </table>

    @if ($reemplaza)
        <p class="aviso">Este certificado reemplaza al {{ $reemplaza->numero }}, que fue anulado.</p>
    @endif

    <h2>Cliente</h2>
    <table class="datos">
        <tr>
            <td class="etiqueta">Cliente</td>
            <td>{{ $orden->cliente->nombre }}</td>
            <td class="etiqueta">Documento</td>
            <td>{{ $orden->cliente->documentoFormateado() ?? '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Dirección</td>
            <td>{{ $orden->cliente->direccion ?? '—' }} {{ $orden->cliente->ciudad ? '· '.$orden->cliente->ciudad : '' }}</td>
            <td class="etiqueta">Orden de trabajo</td>
            <td>{{ $orden->codigo }}</td>
        </tr>
    </table>

    <h2>Instrumento calibrado</h2>
    <table class="datos">
        <tr>
            <td class="etiqueta">Descripción</td>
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
            <td class="etiqueta">TAG</td>
            <td>{{ $instrumento->tag ?? '—' }}</td>
            <td class="etiqueta">Rango / resolución</td>
            <td>{{ $instrumento->rango ?? '—' }} {{ $instrumento->resolucion ? '/ '.$instrumento->resolucion : '' }}</td>
        </tr>
    </table>

    <h2>Calibración</h2>
    <table class="datos">
        <tr>
            <td class="etiqueta">Fecha de calibración</td>
            <td>{{ $certificado->fecha_calibracion->format('d/m/Y') }}</td>
            <td class="etiqueta">Próxima calibración</td>
            <td>{{ $certificado->vigente_hasta?->format('d/m/Y') ?? 'A criterio del cliente' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Lugar</td>
            <td>{{ $orden->en_sitio ? 'En sitio (instalaciones del cliente)' : 'Laboratorio · Barrancabermeja' }}</td>
            <td class="etiqueta">Procedimiento</td>
            <td>{{ $calibracion->procedimiento ?? '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Condiciones</td>
            <td colspan="3">
                Temperatura {{ $calibracion->temperatura_ambiente !== null ? number_format((float) $calibracion->temperatura_ambiente, 1, ',', '.').' °C' : '—' }}
                · Humedad relativa {{ $calibracion->humedad_relativa !== null ? number_format((float) $calibracion->humedad_relativa, 1, ',', '.').' %' : '—' }}
            </td>
        </tr>
    </table>

    <div>
        <h2>Patrones utilizados (trazabilidad)</h2>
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
    </div>

    <div>
        <h2>Resultados</h2>
        @if (! empty($calibracion->puntos))
            @php($unidad = $calibracion->unidad ? " ({$calibracion->unidad})" : '')
            <table class="lista">
                <thead>
                    <tr>
                        <th>#</th>
                        <th class="num">Referencia{{ $unidad }}</th>
                        <th class="num">Lectura promedio{{ $unidad }}</th>
                        <th class="num">Error{{ $unidad }}</th>
                        <th class="num">Repetibilidad (s)</th>
                        <th class="num">U expandida</th>
                        <th class="num">k</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($calibracion->puntos as $numero => $punto)
                        <tr>
                            <td>{{ $numero + 1 }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format($punto['referencia'], 6, ',', '.'), '0'), ',') }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format($punto['promedio'], 6, ',', '.'), '0'), ',') }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format($punto['error'], 6, ',', '.'), '0'), ',') ?: '0' }}</td>
                            <td class="num">{{ $punto['desviacion'] !== null ? rtrim(rtrim(number_format($punto['desviacion'], 6, ',', '.'), '0'), ',') ?: '0' : '—' }}</td>
                            <td class="num">{{ $punto['incertidumbre'] !== null ? '± '.rtrim(rtrim(number_format($punto['incertidumbre'], 6, ',', '.'), '0'), ',') : '—' }}</td>
                            <td class="num">{{ $punto['k'] !== null ? rtrim(rtrim(number_format($punto['k'], 2, ',', '.'), '0'), ',') : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="gris" style="margin: 3px 0 0">Error = lectura promedio − referencia. La incertidumbre expandida U se declara con el factor de cobertura k indicado (≈ 95 %).</p>
        @else
            <p>Los resultados detallados constan en la hoja de cálculo de la calibración, archivada en el laboratorio.</p>
        @endif

        @if ($calibracion->resultado)
            <div class="resultado {{ $calibracion->resultado->value }}">Declaración: {{ $calibracion->resultado->getLabel() }}</div>
        @endif

        @if ($calibracion->observaciones)
            <p><strong>Observaciones:</strong> {{ $calibracion->observaciones }}</p>
        @endif
    </div>

    <p class="notas">
        Los resultados se refieren únicamente al instrumento descrito, en las condiciones y la fecha de la calibración.
        Este certificado no debe reproducirse parcialmente sin autorización escrita del laboratorio.
        La fecha de próxima calibración es una sugerencia; el usuario define el intervalo según el uso del instrumento.
    </p>

    <div>
        <table class="firmas" style="margin-top: 8px; page-break-inside: avoid">
            <tr>
                <td style="height: 40px"></td>
                <td style="height: 40px">@if ($firma)<img src="{{ $firma }}" style="max-height: 38px; max-width: 160px">@endif</td>
            </tr>
            <tr>
                <td class="linea">
                    {{ $calibracion->metrologo?->name }}<br>
                    <span class="gris">Metrólogo · realizó la calibración</span>
                </td>
                <td class="linea">
                    {{ $firmante->name }}<br>
                    <span class="gris">Director técnico · aprobó y firmó electrónicamente el {{ $certificado->emitido_at->format('d/m/Y H:i') }}</span>
                </td>
            </tr>
        </table>

        <table class="verificacion" style="page-break-inside: avoid">
            <tr>
                <td style="width: 80px"><img src="{{ $qr }}" style="width: 72px; height: 72px"></td>
                <td>
                    <strong>Verifique la autenticidad de este certificado</strong><br>
                    Escanee el código QR o ingrese a <strong>{{ $urlCorta }}</strong> con el código
                    <div class="codigo">{{ $certificado->codigo_verificacion }}</div>
                    <span class="gris">La página de verificación muestra el estado actual (vigente, vencido o anulado) y la huella SHA-256 del archivo original.</span>
                </td>
            </tr>
        </table>
    </div>

</body>
</html>
