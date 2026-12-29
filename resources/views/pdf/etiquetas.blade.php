<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    @php
        // Tipografía y QR proporcionales a la altura de la etiqueta.
        $margen = 1.2;
        $qr = $alto - 2 * $margen;
        $base = max(4.2, min(7.5, $alto * 0.2));
    @endphp
    <style>
        @page { margin: 0; }
        html, body { margin: 0; padding: 0; }
        body { font-family: DejaVu Sans, sans-serif; color: #000; }
        .etiqueta { position: relative; width: {{ $ancho }}mm; height: {{ $alto }}mm; overflow: hidden; page-break-after: always; }
        .etiqueta:last-child { page-break-after: auto; }
        .qr { position: absolute; left: {{ $margen }}mm; top: {{ $margen }}mm; width: {{ $qr }}mm; height: {{ $qr }}mm; }
        .texto { position: absolute; left: {{ $qr + 2 * $margen }}mm; top: {{ $margen }}mm; right: {{ $margen }}mm; font-size: {{ $base }}pt; line-height: 1.18; }
        .codigo { font-size: {{ $base * 1.45 }}pt; font-weight: bold; letter-spacing: .3pt; }
        .tenue { font-size: {{ $base * 0.9 }}pt; }
        .titulo { font-weight: bold; font-size: {{ $base * 1.05 }}pt; }
        .logo { height: {{ $alto * 0.15 }}mm; margin-bottom: .4mm; }
    </style>
</head>
<body>
    @foreach ($certificados as $certificado)
        <div class="etiqueta">
            <img class="qr" src="{{ $qrs[$certificado->getKey()] }}">
            <div class="texto">
                @if ($logo)<img class="logo" src="{{ $logo }}"><br>@endif
                <span class="titulo">CALIBRADO</span><br>
                <span class="tenue">Cert. {{ $certificado->numero }}</span><br>
                Cal: {{ $certificado->fecha_calibracion->format('d/m/Y') }}<br>
                Próx: {{ $certificado->vigente_hasta?->format('d/m/Y') ?? '—' }}<br>
                @if ($tamano === 'grande' && $certificado->instrumento?->tag)
                    <span class="tenue">TAG {{ $certificado->instrumento->tag }}</span><br>
                @endif
                <span class="codigo">{{ $certificado->codigo_verificacion }}</span><br>
                <span class="tenue">{{ $urlCorta }}</span>
            </div>
        </div>
    @endforeach
</body>
</html>
