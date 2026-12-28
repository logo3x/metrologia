@php
    $orden = $getRecord();
    $items = $orden->items()->with(['instrumento', 'calibracion.certificado'])->get();
    // El cliente solo ve los comentarios públicos (los motivos técnicos son internos).
    $comentarios = $orden->historial()->where('publico', true)->whereNotNull('comentario')->get()->groupBy('item_orden_id');
@endphp

<div class="divide-y divide-gray-200 rounded-lg ring-1 ring-gray-950/5 dark:divide-white/5 dark:ring-white/10">
    @foreach ($items as $item)
        @php($certificado = $item->calibracion?->certificado)
        <div class="flex flex-col gap-2 p-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="font-medium text-gray-950 dark:text-white">{{ $item->instrumento->descripcion }}</p>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $item->instrumento->nombreCompleto() }}</p>
                @foreach ($comentarios->get($item->getKey(), collect()) as $comentario)
                    <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">{{ $comentario->created_at->format('d/m/Y') }} · {{ $comentario->comentario }}</p>
                @endforeach
            </div>
            <div class="flex shrink-0 items-center gap-3">
                <x-filament::badge :color="$item->estado->getColor()">{{ $item->estado->getLabel() }}</x-filament::badge>
                @if ($certificado)
                    <x-filament::link :href="route('filament.portal.certificados.pdf', $certificado)" target="_blank" icon="heroicon-o-arrow-down-tray">
                        {{ $certificado->numero }}
                    </x-filament::link>
                @endif
            </div>
        </div>
    @endforeach
</div>
