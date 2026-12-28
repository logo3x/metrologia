@php($bloqueadas = $this->getCuentasBloqueadas())

<x-filament::section
    heading="Cuentas bloqueadas ahora"
    :description="$bloqueadas->isEmpty() ? 'Ninguna cuenta está bloqueada en este momento.' : 'Se desbloquean solas al cumplirse los 15 minutos.'"
    icon="heroicon-o-lock-closed"
    :icon-color="$bloqueadas->isEmpty() ? 'gray' : 'danger'"
>
    @if ($bloqueadas->isNotEmpty())
        <ul class="divide-y divide-gray-100 dark:divide-white/5">
            @foreach ($bloqueadas as $bloqueada)
                <li class="flex items-center justify-between gap-4 py-3">
                    <div>
                        <p class="font-medium text-gray-950 dark:text-white">{{ $bloqueada['cuenta']->name }}</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            {{ $bloqueada['cuenta']->email ?? $bloqueada['cuenta']->documento_identidad }}
                            · faltan {{ $bloqueada['minutos'] }} min
                        </p>
                    </div>
                    {{ ($this->desbloquearAction)(['usuario' => $bloqueada['cuenta']->getKey()]) }}
                </li>
            @endforeach
        </ul>
    @endif
</x-filament::section>
