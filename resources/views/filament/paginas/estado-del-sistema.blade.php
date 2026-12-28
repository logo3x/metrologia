@php
    $revision = $this->getRevision();
    $tareas = $this->getTareas();
    $colores = ['bien' => 'success', 'aviso' => 'warning', 'falla' => 'danger'];
    $iconos = ['bien' => 'heroicon-o-check-circle', 'aviso' => 'heroicon-o-exclamation-triangle', 'falla' => 'heroicon-o-x-circle'];
    $etiquetas = ['bien' => 'Bien', 'aviso' => 'Aviso', 'falla' => 'Falla'];
@endphp

<div class="grid gap-6">
    <x-filament::section heading="Revisión del servidor">
        <ul class="divide-y divide-gray-100 dark:divide-white/5">
            @foreach ($revision as $resultado)
                <li class="flex items-start gap-3 py-3">
                    <x-filament::icon :icon="$iconos[$resultado['estado']]" @class([
                        'mt-0.5 h-5 w-5 shrink-0',
                        'text-success-600 dark:text-success-400' => $resultado['estado'] === 'bien',
                        'text-warning-600 dark:text-warning-400' => $resultado['estado'] === 'aviso',
                        'text-danger-600 dark:text-danger-400' => $resultado['estado'] === 'falla',
                    ]) />
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-gray-950 dark:text-white">{{ $resultado['nombre'] }}</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $resultado['detalle'] }}</p>
                    </div>
                    <x-filament::badge :color="$colores[$resultado['estado']]">{{ $etiquetas[$resultado['estado']] }}</x-filament::badge>
                </li>
            @endforeach
        </ul>
    </x-filament::section>

    <x-filament::section heading="Tareas programadas" description="Las dispara el Programador de tareas de Windows con php artisan schedule:run cada minuto.">
        @if ($tareas->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">No hay tareas programadas.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-gray-500 dark:text-gray-400">
                        <tr>
                            <th class="py-2 pe-4 font-medium">Tarea</th>
                            <th class="py-2 pe-4 font-medium">Próxima</th>
                            <th class="py-2 pe-4 font-medium">Última</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($tareas as $tarea)
                            <tr>
                                <td class="py-2 pe-4">
                                    <p class="font-medium text-gray-950 dark:text-white">{{ $tarea['nombre'] }}</p>
                                    <p class="font-mono text-xs text-gray-500 dark:text-gray-400">{{ $tarea['cuando'] }}</p>
                                </td>
                                <td class="py-2 pe-4 text-gray-700 dark:text-gray-300">{{ $tarea['proxima']->format('d/m/Y H:i') }}</td>
                                <td class="py-2 pe-4">
                                    @if ($tarea['ultima'] === null)
                                        <span class="text-gray-500 dark:text-gray-400">Nunca</span>
                                    @else
                                        <x-filament::badge :color="$tarea['bien'] ? 'success' : 'danger'" :tooltip="$tarea['error']">
                                            {{ $tarea['ultima']->diffForHumans() }}
                                        </x-filament::badge>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</div>
