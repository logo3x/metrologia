<?php

namespace App\Filament\Resources\EnlacesCortos\Pages;

use App\Filament\Resources\EnlacesCortos\EnlaceCortoResource;
use App\Models\EnlaceCorto;
use App\Services\EnlacesCortos\EnlacesCortos;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Carbon;

class ManageEnlacesCortos extends ManageRecords
{
    protected static string $resource = EnlaceCortoResource::class;

    public function getSubheading(): ?string
    {
        return 'Direcciones cortas de '.EnlacesCortos::base().' que redirigen a donde usted diga y cuentan las visitas.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->using(fn (array $data): EnlaceCorto => app(EnlacesCortos::class)->crear(
                    $data['destino'],
                    $data['titulo'] ?? null,
                    $data['codigo'] ?? null,
                    filled($data['vence_at'] ?? null) ? Carbon::parse($data['vence_at']) : null,
                    auth()->user(),
                )),
        ];
    }
}
