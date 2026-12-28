@use('App\Services\Calibraciones\HojaDeCalculo')
@use('App\Support\Numero')
@php
    $nombres = ['repetibilidad' => 'Repetibilidad', 'resolucion' => 'Resolución', 'patron' => 'Patrón', 'histeresis' => 'Histéresis', 'adicionales' => 'Otras'];
    $puntos = collect($getState() ?? [])->values()->map(fn (array $p, int $i) => [
        'numero' => $i + 1,
        'referencia' => Numero::formato($p['referencia'] ?? null),
        'subiendo' => collect($p['lecturas'] ?? [])->map(fn ($l) => Numero::formato($l))->implode(' · '),
        'bajando' => collect($p['lecturas_descenso'] ?? [])->map(fn ($l) => Numero::formato($l))->implode(' · '),
        'promedio' => Numero::formato($p['promedio'] ?? null),
        'error' => Numero::conSigno($p['error'] ?? null),
        'histeresis' => Numero::formato($p['histeresis'] ?? null),
        'presupuesto' => collect($nombres)
            ->filter(fn ($nombre, $clave) => ($p['contribuciones'][$clave] ?? null) !== null)
            ->map(fn ($nombre, $clave) => $nombre.' '.Numero::cifras($p['contribuciones'][$clave]))
            ->values()->all(),
        'combinada' => isset($p['incertidumbre_combinada']) ? Numero::cifras($p['incertidumbre_combinada']) : null,
        'incertidumbre' => ($p['incertidumbre'] ?? null) !== null ? '± '.Numero::formato($p['incertidumbre']) : '—',
        'k' => Numero::formato($p['k'] ?? null, 2),
        'conformidad' => $p['conformidad'] ?? null,
    ]);
    $descenso = $puntos->contains(fn ($p) => $p['bajando'] !== '');
    $conformidad = $puntos->contains(fn ($p) => $p['conformidad'] !== null);
    $color = fn (?string $estado) => match ($estado) { HojaDeCalculo::CONFORME => 'success', HojaDeCalculo::NO_CONFORME => 'danger', default => 'warning' };
@endphp

@if ($puntos->isEmpty())
    <p class="text-sm text-gray-500 dark:text-gray-400">Sin puntos registrados (ver la hoja de cálculo adjunta).</p>
@else
    {{-- Se adapta al ancho de la sección (no al de la pantalla): con el menú lateral abierto o en el celular, cada punto pasa a ser una tarjeta. --}}
    <div class="@container">
        {{-- Tarjetas: secciones angostas. --}}
        <div class="space-y-3 @4xl:hidden">
            @foreach ($puntos as $punto)
                <div class="rounded-lg p-3 ring-1 ring-gray-950/5 dark:ring-white/10">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">
                            Punto {{ $punto['numero'] }} · <span class="font-mono">{{ $punto['referencia'] }}</span>
                        </p>
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-sm whitespace-nowrap">{{ $punto['incertidumbre'] }} <span class="text-gray-500">(k={{ $punto['k'] }})</span></span>
                            @if ($punto['conformidad'] !== null)
                                <x-filament::badge :color="$color($punto['conformidad'])">{{ HojaDeCalculo::etiquetaConformidad($punto['conformidad']) }}</x-filament::badge>
                            @endif
                        </div>
                    </div>

                    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm @md:grid-cols-4">
                        <div class="col-span-2">
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $descenso ? 'Subiendo / bajando' : 'Lecturas' }}</dt>
                            <dd class="font-mono text-xs">
                                {{ $punto['subiendo'] }}
                                @if ($punto['bajando'] !== '')<br><span class="text-gray-500">↓ {{ $punto['bajando'] }}</span>@endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">Promedio</dt>
                            <dd class="font-mono">{{ $punto['promedio'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">Error</dt>
                            <dd class="font-mono">{{ $punto['error'] }}</dd>
                        </div>
                        @if ($descenso)
                            <div>
                                <dt class="text-xs text-gray-500 dark:text-gray-400">Histéresis</dt>
                                <dd class="font-mono">{{ $punto['histeresis'] }}</dd>
                            </div>
                        @endif
                        <div class="col-span-2 @md:col-span-3">
                            <dt class="text-xs text-gray-500 dark:text-gray-400">Presupuesto (u estándar)</dt>
                            <dd class="text-xs text-gray-600 dark:text-gray-400">
                                {{ implode(' · ', $punto['presupuesto']) }}
                                @if ($punto['combinada'] !== null)<br><span class="font-medium">u combinada {{ $punto['combinada'] }}</span>@endif
                            </dd>
                        </div>
                    </dl>
                </div>
            @endforeach
        </div>

        {{-- Tabla: secciones anchas. --}}
        <div class="hidden overflow-x-auto rounded-lg ring-1 ring-gray-950/5 @4xl:block dark:ring-white/10">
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
                    @foreach ($puntos as $punto)
                        <tr class="align-top">
                            <td class="px-3 py-2 text-gray-500">{{ $punto['numero'] }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ $punto['referencia'] }}</td>
                            <td class="px-3 py-2 font-mono text-xs whitespace-nowrap">
                                {{ $punto['subiendo'] }}
                                @if ($punto['bajando'] !== '')<br><span class="text-gray-500">↓ {{ $punto['bajando'] }}</span>@endif
                            </td>
                            <td class="px-3 py-2 text-right font-mono">{{ $punto['promedio'] }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ $punto['error'] }}</td>
                            @if ($descenso)<td class="px-3 py-2 text-right font-mono">{{ $punto['histeresis'] }}</td>@endif
                            <td class="px-3 py-2 text-xs text-gray-600 dark:text-gray-400">
                                @foreach ($punto['presupuesto'] as $contribucion)
                                    <div class="whitespace-nowrap">{{ $contribucion }}</div>
                                @endforeach
                                @if ($punto['combinada'] !== null)
                                    <div class="whitespace-nowrap font-medium">u combinada {{ $punto['combinada'] }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-right font-mono whitespace-nowrap">
                                {{ $punto['incertidumbre'] }} <span class="text-gray-500">({{ $punto['k'] }})</span>
                            </td>
                            @if ($conformidad)
                                <td class="px-3 py-2">
                                    <x-filament::badge :color="$color($punto['conformidad'])">
                                        {{ HojaDeCalculo::etiquetaConformidad($punto['conformidad']) ?? '—' }}
                                    </x-filament::badge>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
