<x-mail::message>
# Copia de seguridad

Copia del **{{ $fecha }}** ({{ $tamano }}): `{{ $archivo }}`.

@if ($adjuntar)
Va adjunta a este correo. Guárdela en un lugar seguro y fuera del servidor: contiene todos los datos del laboratorio.
@else
Pesa más de lo que admite el correo, así que no va adjunta. Descárguela desde **Administración → Copias de seguridad** en el panel.
@endif

Recibe este correo porque es administrador de {{ config('app.name') }}.
</x-mail::message>
