<x-mail::message>
# Patrones que requieren atención

Un patrón vencido no se puede usar en ninguna calibración hasta que se registre su nueva calibración.

<x-mail::table>
| Código | Patrón | Vence | Estado |
|:--|:--|:--|:--|
@foreach ($patrones as $patron)
| {{ $patron->codigo }} | {{ $patron->nombre }} | {{ $patron->fecha_vencimiento->format('d/m/Y') }} | {{ $patron->estado()->getLabel() }} |
@endforeach
</x-mail::table>

{{ config('app.name') }}
</x-mail::message>
