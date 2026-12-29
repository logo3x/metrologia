<x-mail::message>
# Calibración de sus equipos

Le recordamos la fecha sugerida de próxima calibración de estos equipos de **{{ $certificados->first()?->cliente?->nombre }}**:

<x-mail::table>
| Equipo | Serie / TAG | Certificado | Próxima calibración | Estado |
|:--|:--|:--|:--|:--|
@foreach ($certificados as $certificado)
@php($dias = $certificado->diasParaVencer())
| {{ $certificado->instrumento?->descripcion }} | {{ collect([$certificado->instrumento?->numero_serie, $certificado->instrumento?->tag])->filter()->implode(' / ') ?: '—' }} | {{ $certificado->numero }} | {{ $certificado->vigente_hasta->format('d/m/Y') }} | {{ $dias < 0 ? 'Vencida hace '.abs($dias).' días' : ($dias === 0 ? 'Vence hoy' : 'Faltan '.$dias.' días') }} |
@endforeach
</x-mail::table>

Para programar la calibración, responda este correo o comuníquese con el laboratorio. Un equipo con la calibración vencida puede dar mediciones fuera de tolerancia.

Puede verificar cualquier certificado en {{ \App\Services\Certificados\Certificados::urlCorta() }} con el código impreso en la etiqueta.

{{ config('app.name') }}
</x-mail::message>
