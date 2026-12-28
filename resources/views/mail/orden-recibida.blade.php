<x-mail::message>
# Recibimos sus instrumentos

{{ $orden->cliente->nombre }}: el {{ $orden->recibido_at->format('d/m/Y \a \l\a\s H:i') }} ingresaron al laboratorio de metrología.

<x-mail::panel>
Código de su orden: **{{ $orden->codigo }}**

Con él puede ver en qué va cada equipo, sin crear cuenta.
</x-mail::panel>

<x-mail::button :url="route('seguimiento.corto', ['codigo' => $orden->codigo])">
Ver el estado de mi orden
</x-mail::button>

<x-mail::table>
| Instrumento | Serie | TAG |
|:--|:--|:--|
@foreach ($items as $item)
| {{ $item->instrumento->descripcion }} {{ trim($item->instrumento->marca.' '.$item->instrumento->modelo) }} | {{ $item->instrumento->numero_serie ?? '—' }} | {{ $item->instrumento->tag ?? '—' }} |
@endforeach
</x-mail::table>

Para consultar le pediremos también el NIT o cédula del cliente, o este correo. También puede escribir {{ \App\Services\EnlacesCortos\EnlacesCortos::seguimiento($orden->codigo) }} en el navegador.

{{ config('app.name') }}
</x-mail::message>
