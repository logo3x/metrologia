<?php

namespace App\Filament\Portal\Widgets;

use App\Filament\Portal\Resources\Flota\FlotaResource;
use App\Models\Instrumento;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Semáforo de la flota del cliente: cuántos equipos en cada estado. */
class ResumenFlota extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $flota = fn () => Instrumento::query()->delAlcanceDe(auth()->user())->where('activo', true);
        $enlace = fn (string $estado) => FlotaResource::getUrl('index', ['filters' => ['calibracion' => ['value' => $estado]]]);

        return [
            Stat::make('Equipos en uso', $flota()->count())
                ->icon('heroicon-o-wrench-screwdriver')
                ->url(FlotaResource::getUrl('index')),
            Stat::make('Calibración vigente', $flota()->conVigencia('vigente')->count())
                ->color('success')
                ->icon('heroicon-o-check-badge')
                ->url($enlace('vigente')),
            Stat::make('Vencen en 30 días', $flota()->conVigencia('por_vencer')->count())
                ->color('warning')
                ->icon('heroicon-o-clock')
                ->url($enlace('por_vencer')),
            Stat::make('Calibración vencida', $flota()->conVigencia('vencida')->count())
                ->color('danger')
                ->icon('heroicon-o-exclamation-triangle')
                ->url($enlace('vencida')),
        ];
    }
}
