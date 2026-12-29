<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    @php
        // Medidas en mm, proporcionales al tamaño; todo en una sola tinta (impresoras térmicas).
        $marco = 0.8;
        $relleno = 1;
        $interior = $alto - 2 * $marco;
        $qr = $interior - 2 * $relleno;
        $izquierdaTexto = $marco + $qr + 2.2 * $relleno;
        $base = max(4.3, min(6.8, $alto * 0.2));
        $grande = $tamano === 'grande';
    @endphp
    <style>
        @page { margin: 0; }
        html, body { margin: 0; padding: 0; }
        body { font-family: DejaVu Sans, sans-serif; color: #000; }
        .etiqueta { position: relative; width: {{ $ancho }}mm; height: {{ $alto }}mm; overflow: hidden; page-break-after: always; }
        .etiqueta:last-child { page-break-after: auto; }
        .marco { position: absolute; left: {{ $marco }}mm; top: {{ $marco }}mm; width: {{ $ancho - 2 * $marco }}mm; height: {{ $interior }}mm; border: 0.25mm solid #000; border-radius: 1mm; }
        .qr { position: absolute; left: {{ $marco + $relleno }}mm; top: {{ $marco + $relleno }}mm; width: {{ $qr }}mm; height: {{ $qr }}mm; }
        .texto { position: absolute; left: {{ $izquierdaTexto }}mm; top: {{ $marco + $relleno }}mm; right: {{ $marco + $relleno }}mm; font-size: {{ $base }}pt; line-height: 1.15; }
        .logo { height: {{ $alto * 0.13 }}mm; margin-bottom: {{ $alto * 0.012 }}mm; }
        .estado { background: #000; color: #fff; font-weight: bold; text-align: center; font-size: {{ $base * 1.1 }}pt; letter-spacing: {{ $base * 0.12 }}pt; padding: {{ $base * 0.06 }}mm 0; }
        .certificado { text-align: center; font-size: {{ $base * 0.84 }}pt; margin-top: {{ $base * 0.1 }}mm; white-space: nowrap; }
        .filas { width: 100%; border-collapse: collapse; margin-top: {{ $base * 0.12 }}mm; }
        .filas td { padding: 0; vertical-align: baseline; white-space: nowrap; }
        .filas .rotulo { font-size: {{ $base * 0.82 }}pt; width: 1%; padding-right: {{ $base * 0.25 }}mm; }
        .filas .valor { font-weight: bold; }
        .codigo { border: 0.25mm solid #000; text-align: center; margin-top: {{ $base * 0.15 }}mm; padding: {{ $base * 0.04 }}mm 0 {{ $base * 0.07 }}mm; }
        .codigo .rotulo { font-size: {{ $base * 0.68 }}pt; display: block; }
        .codigo .valor { font-size: {{ $base * 1.4 }}pt; font-weight: bold; letter-spacing: .3pt; display: block; line-height: 1.05; }
        .url { font-size: {{ $base * 0.78 }}pt; text-align: center; margin-top: {{ $base * 0.06 }}mm; }
    </style>
</head>
<body>
    @foreach ($certificados as $certificado)
        <div class="etiqueta">
            <div class="marco"></div>
            <img class="qr" src="{{ $qrs[$certificado->getKey()] }}">
            <div class="texto">
                @if ($logo)<img class="logo" src="{{ $logo }}">@endif
                <div class="estado">CALIBRADO</div>
                <div class="certificado">Cert. {{ $certificado->numero }}</div>
                <table class="filas">
                    <tr><td class="rotulo">Calibrado</td><td class="valor">{{ $certificado->fecha_calibracion->format('d/m/Y') }}</td></tr>
                    <tr><td class="rotulo">Próxima</td><td class="valor">{{ $certificado->vigente_hasta?->format('d/m/Y') ?? '—' }}</td></tr>
                    @if ($grande && $certificado->instrumento?->tag)
                        <tr><td class="rotulo">TAG</td><td class="valor">{{ $certificado->instrumento->tag }}</td></tr>
                    @endif
                </table>
                <div class="codigo">
                    @if ($grande)<span class="rotulo">Código de verificación</span>@endif
                    <span class="valor">{{ $certificado->codigo_verificacion }}</span>
                </div>
                <div class="url">{{ $urlCorta }}</div>
            </div>
        </div>
    @endforeach
</body>
</html>
