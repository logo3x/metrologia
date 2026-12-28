@php($resumen = $this->getResumen())

<div class="grid gap-6 lg:grid-cols-2">
    <x-filament::section heading="Correo" icon="heroicon-o-envelope" :icon-color="$resumen['correo']['sale'] ? 'success' : 'warning'">
        <dl class="grid gap-3 text-sm">
            <div class="flex justify-between gap-4">
                <dt class="text-gray-500 dark:text-gray-400">Cómo sale</dt>
                <dd class="font-medium text-gray-950 dark:text-white">
                    {{ match ($resumen['correo']['mailer']) {
                        'graph' => 'Microsoft 365 (Graph)',
                        'smtp' => 'SMTP',
                        'log' => 'No sale (se escribe en el log)',
                        'array' => 'No sale (pruebas)',
                        default => $resumen['correo']['mailer'],
                    } }}
                </dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-gray-500 dark:text-gray-400">Remitente</dt>
                <dd class="font-medium text-gray-950 dark:text-white">{{ $resumen['correo']['nombre'] }} &lt;{{ $resumen['correo']['remitente'] }}&gt;</dd>
            </div>
            @if ($resumen['correo']['buzon'])
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Buzón de Microsoft 365</dt>
                    <dd class="font-medium text-gray-950 dark:text-white">{{ $resumen['correo']['buzon'] }}</dd>
                </div>
            @endif
        </dl>
        @unless ($resumen['correo']['sale'])
            <p class="mt-4 text-sm text-warning-700 dark:text-warning-400">
                Ningún correo sale: no se ofrece recuperar la contraseña y los avisos quedan solo en la campana del panel.
                Para Microsoft 365, ponga MAIL_MAILER=graph y MAIL_GRAPH_BUZON en el .env del servidor.
            </p>
        @endunless
    </x-filament::section>

    <x-filament::section heading="Cola de tareas" icon="heroicon-o-queue-list">
        <dl class="grid gap-3 text-sm">
            <div class="flex justify-between gap-4">
                <dt class="text-gray-500 dark:text-gray-400">Conexión</dt>
                <dd class="font-medium text-gray-950 dark:text-white">{{ $resumen['cola']['conexion'] }}</dd>
            </div>
            @if ($resumen['cola']['esperando'] !== null)
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Esperando</dt>
                    <dd class="font-medium text-gray-950 dark:text-white">{{ $resumen['cola']['esperando'] }}</dd>
                </div>
            @endif
            @if ($resumen['cola']['fallidas'] !== null)
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Fallidas</dt>
                    <dd @class(['font-medium', 'text-danger-600 dark:text-danger-400' => $resumen['cola']['fallidas'] > 0, 'text-gray-950 dark:text-white' => $resumen['cola']['fallidas'] === 0])>{{ $resumen['cola']['fallidas'] }}</dd>
                </div>
            @endif
        </dl>
        <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">
            La cola la atiende el Programador de tareas de Windows con <code>php artisan schedule:run</code> cada minuto.
        </p>
    </x-filament::section>
</div>
