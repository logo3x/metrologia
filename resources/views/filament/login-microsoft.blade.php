{{-- Botón «Entrar con Microsoft 365» bajo el formulario de login (solo si está configurado). --}}
@if (\App\Http\Controllers\Auth\AzureController::configurado())
    <div class="flex flex-col gap-y-4">
        <div class="flex items-center gap-x-3 text-sm text-gray-500 dark:text-gray-400">
            <span class="h-px flex-1 bg-gray-200 dark:bg-white/10"></span>
            o
            <span class="h-px flex-1 bg-gray-200 dark:bg-white/10"></span>
        </div>
        <x-filament::button tag="a" :href="route('auth.azure')" color="gray" outlined class="w-full">
            Entrar con Microsoft 365 (personal Confipetrol)
        </x-filament::button>
    </div>
@endif

<p class="text-center text-sm text-gray-500 dark:text-gray-400">
    ¿Es cliente del laboratorio? <x-filament::link :href="url('/portal')" size="sm">Ingrese al portal de clientes</x-filament::link>
</p>
