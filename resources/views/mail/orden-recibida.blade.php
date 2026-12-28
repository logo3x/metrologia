<x-mail::message>
# Recibimos sus instrumentos

{{ $orden->cliente->nombre }}: el {{ $orden->recibido_at->format('d/m/Y \a \l\a\s H:i') }} ingresaron al laboratorio de metrología.

<x-mail::panel>
Código de su orden: **{{ $orden->codigo }}**

Guárdelo: es el que debe indicar en cualquier consulta sobre estos equipos.
</x-mail::panel>

<x-mail::table>
| Instrumento | Serie | TAG |
|:--|:--|:--|
@foreach ($items as $item)
| {{ $item->instrumento->descripcion }} {{ trim($item->instrumento->marca.' '.$item->instrumento->modelo) }} | {{ $item->instrumento->numero_serie ?? '—' }} | {{ $item->instrumento->tag ?? '—' }} |
@endforeach
</x-mail::table>

Le avisaremos cuando estén listos para entrega.

{{ config('app.name') }}
</x-mail::message>
