@php
    $certificados = $getRecord()->certificados()->latest('emitido_at')->latest('id')->get();
@endphp

@if ($certificados->isEmpty())
    <p class="text-sm text-gray-500 dark:text-gray-400">Este equipo aún no tiene certificados.</p>
@else
    <div class="overflow-x-auto rounded-lg ring-1 ring-gray-950/5 dark:ring-white/10">
        <table class="w-full divide-y divide-gray-200 text-sm dark:divide-white/5">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr class="text-left text-xs font-semibold text-gray-600 dark:text-gray-300">
                    <th class="px-3 py-2">Certificado</th>
                    <th class="px-3 py-2">Calibrado</th>
                    <th class="px-3 py-2">Próxima calibración</th>
                    <th class="px-3 py-2">Estado</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                @foreach ($certificados as $certificado)
                    <tr>
                        <td class="px-3 py-2 font-mono">{{ $certificado->numero }}</td>
                        <td class="px-3 py-2">{{ $certificado->fecha_calibracion->format('d/m/Y') }}</td>
                        <td class="px-3 py-2">{{ $certificado->vigente_hasta?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-3 py-2">
                            <x-filament::badge :color="$certificado->vigencia()->getColor()">{{ $certificado->vigencia()->getLabel() }}</x-filament::badge>
                        </td>
                        <td class="px-3 py-2 text-right">
                            @unless ($certificado->estaAnulado())
                                <x-filament::link :href="route('filament.portal.certificados.pdf', $certificado)" target="_blank" icon="heroicon-o-arrow-down-tray">
                                    PDF
                                </x-filament::link>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
