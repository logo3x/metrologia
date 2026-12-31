<x-mail::message>
@if ($dias !== null && $dias < 0)
# La acreditación ONAC está vencida

Desde el {{ $vencimiento->format('d/m/Y') }} los certificados que se emiten **no declaran la acreditación** ni llevan el símbolo de ONAC.
@else
# La acreditación ONAC vence en {{ $dias }} {{ $dias === 1 ? 'día' : 'días' }}

Después del {{ $vencimiento?->format('d/m/Y') }} los certificados que se emitan dejarán de declarar la acreditación y de llevar el símbolo de ONAC.
@endif

<x-mail::table>
| Acreditación | Norma | Vence |
|:--|:--|:--|
| {{ $numero }} | {{ $norma }} | {{ $vencimiento?->format('d/m/Y') }} |
</x-mail::table>

Cuando ONAC renueve la acreditación, actualice `LAB_ONAC_VENCIMIENTO` en el archivo `.env` del servidor y ejecute `php artisan optimize`.

{{ config('app.name') }}
</x-mail::message>
