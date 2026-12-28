@php($resumen = $this->getResumen())

<div class="grid gap-6">
    @foreach ($resumen['avisos'] as $aviso)
        <div class="flex items-start gap-3 rounded-xl bg-warning-50 p-4 text-sm text-warning-800 ring-1 ring-warning-600/20 dark:bg-warning-400/10 dark:text-warning-300 dark:ring-warning-400/30">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5 shrink-0" />
            <p>{{ $aviso }}</p>
        </div>
    @endforeach

    <x-filament::section>
        <dl class="grid gap-4 sm:grid-cols-3">
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Copias guardadas</dt>
                <dd class="text-2xl font-semibold text-gray-950 dark:text-white">{{ $resumen['cantidad'] }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Espacio que ocupan</dt>
                <dd class="text-2xl font-semibold text-gray-950 dark:text-white">{{ $resumen['total'] }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Reciben la copia de los lunes</dt>
                <dd class="text-sm font-medium text-gray-950 dark:text-white">{{ $resumen['semanales'] === [] ? 'Nadie' : implode(', ', $resumen['semanales']) }}</dd>
            </div>
        </dl>
    </x-filament::section>
</div>
