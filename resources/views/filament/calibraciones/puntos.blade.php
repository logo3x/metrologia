@use('App\Services\Calibraciones\HojaDeCalculo')
@use('App\Support\Numero')
@php
    $puntos = $getState() ?? [];
    $descenso = collect($puntos)->contains(fn ($p) => ! empty($p['lecturas_descenso']));
    $conformidad = collect($puntos)->contains(fn ($p) => ($p['conformidad'] ?? null) !== null);
    $nombres = ['repetibilidad' => 'Repetibilidad', 'resolucion' => 'Resolución', 'patron' => 'Patrón', 'histeresis' => 'Histéresis', 'adicionales' => 'Otras'];
@endphp

@if (empty($puntos))
    <p class="text-sm text-gray-500 dark:text-gray-400">Sin puntos registrados (ver la hoja de cálculo adjunta).</p>
@else
    <div class="overflow-x-auto rounded-lg ring-1 ring-gray-950/5 dark:ring-white/10">
        <table class="w-full divide-y divide-gray-200 text-sm dark:divide-white/5">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr class="text-left text-xs font-semibold text-gray-600 dark:text-gray-300">
                    <th class="px-3 py-2">#</th>
                    <th class="px-3 py-2 text-right">Referencia</th>
                    <th class="px-3 py-2">{{ $descenso ? 'Subiendo / bajando' : 'Lecturas' }}</th>
                    <th class="px-3 py-2 text-right">Promedio</th>
                    <th class="px-3 py-2 text-right">Error</th>
                    @if ($descenso)<th class="px-3 py-2 text-right">Histéresis</th>@endif
                    <th class="px-3 py-2">Presupuesto (u estándar)</th>
                    <th class="px-3 py-2 text-right">U (k)</th>
                    @if ($conformidad)<th class="px-3 py-2">Conformidad</th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                @foreach ($puntos as $i => $punto)
                    <tr class="align-top">
                        <td class="px-3 py-2 text-gray-500">{{ $i + 1 }}</td>
                        <td class="px-3 py-2 text-right font-mono">{{ Numero::formato($punto['referencia'] ?? null) }}</td>
                        <td class="px-3 py-2 font-mono text-xs">
                            {{ collect($punto['lecturas'] ?? [])->map(fn ($l) => Numero::formato($l))->implode(' · ') }}
                            @if (! empty($punto['lecturas_descenso']))
                                <br><span class="text-gray-500">↓ {{ collect($punto['lecturas_descenso'])->map(fn ($l) => Numero::formato($l))->implode(' · ') }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-right font-mono">{{ Numero::formato($punto['promedio'] ?? null) }}</td>
                        <td class="px-3 py-2 text-right font-mono">{{ Numero::conSigno($punto['error'] ?? null) }}</td>
                        @if ($descenso)<td class="px-3 py-2 text-right font-mono">{{ Numero::formato($punto['histeresis'] ?? null) }}</td>@endif
                        <td class="px-3 py-2 text-xs text-gray-600 dark:text-gray-400">
                            @foreach ($nombres as $clave => $nombre)
                                @if (($punto['contribuciones'][$clave] ?? null) !== null)
                                    <span class="whitespace-nowrap">{{ $nombre }} {{ Numero::formato($punto['contribuciones'][$clave], 8) }}</span>@if (! $loop->last) · @endif
                                @endif
                            @endforeach
                            @isset($punto['incertidumbre_combinada'])
                                <br><span class="font-medium">u combinada {{ Numero::formato($punto['incertidumbre_combinada'], 8) }}</span>
                            @endisset
                        </td>
                        <td class="px-3 py-2 text-right font-mono whitespace-nowrap">
                            {{ ($punto['incertidumbre'] ?? null) !== null ? '± '.Numero::formato($punto['incertidumbre']) : '—' }}
                            <span class="text-gray-500">({{ Numero::formato($punto['k'] ?? null, 2) }})</span>
                        </td>
                        @if ($conformidad)
                            <td class="px-3 py-2">
                                @php($estado = $punto['conformidad'] ?? null)
                                <x-filament::badge :color="match ($estado) { HojaDeCalculo::CONFORME => 'success', HojaDeCalculo::NO_CONFORME => 'danger', default => 'warning' }">
                                    {{ HojaDeCalculo::etiquetaConformidad($estado) ?? '—' }}
                                </x-filament::badge>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
