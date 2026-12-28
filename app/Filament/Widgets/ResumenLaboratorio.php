<?php

namespace App\Filament\Widgets;

use App\Enums\EstadoCalibracion;
use App\Enums\EstadoOrden;
use App\Filament\Resources\Calibraciones\CalibracionResource;
use App\Filament\Resources\Instrumentos\InstrumentoResource;
use App\Filament\Resources\OrdenesTrabajo\OrdenTrabajoResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Indicadores del inicio (manual de identidad, «dashboard con KPIs»). Cada
 * cifra sale de la misma consulta del listado al que enlaza, así respeta el
 * alcance de la persona, y solo se muestra si puede abrir ese listado.
 */
class ResumenLaboratorio extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return OrdenTrabajoResource::canViewAny() || CalibracionResource::canViewAny() || InstrumentoResource::canViewAny();
    }

    /** Con los cinco indicadores, una sola fila en pantallas anchas (si no, quedaban 3 + 2). */
    protected function getColumns(): int|array|null
    {
        $cantidad = count($this->getCachedStats());

        return $cantidad === 5 ? ['@md' => 3, '@4xl' => 5, '!@lg' => 5] : parent::getColumns();
    }

    /** @return list<Stat> */
    protected function getStats(): array
    {
        return [
            ...$this->ordenes(),
            ...$this->calibraciones(),
            ...$this->vigencias(),
        ];
    }

    /** @return list<Stat> */
    private function ordenes(): array
    {
        if (! OrdenTrabajoResource::canViewAny()) {
            return [];
        }

        $abiertas = OrdenTrabajoResource::getEloquentQuery()
            ->whereNotIn('estado', [EstadoOrden::Entregado->value, EstadoOrden::Anulada->value])
            ->count();

        return [
            Stat::make('Órdenes en proceso', $abiertas)
                ->description('Sin entregar')
                ->icon('heroicon-o-clipboard-document-list')
                ->url(OrdenTrabajoResource::getUrl('index')),
        ];
    }

    /** @return list<Stat> */
    private function calibraciones(): array
    {
        if (! CalibracionResource::canViewAny()) {
            return [];
        }

        $enRevision = CalibracionResource::getEloquentQuery()->where('estado', EstadoCalibracion::EnRevision->value)->count();

        return [
            Stat::make('En revisión técnica', $enRevision)
                ->description('Calibraciones por aprobar')
                ->color($enRevision > 0 ? 'info' : 'gray')
                ->icon('heroicon-o-document-magnifying-glass')
                ->url(CalibracionResource::getUrl('index', ['tab' => 'revision'])),
        ];
    }

    /** @return list<Stat> */
    private function vigencias(): array
    {
        if (! InstrumentoResource::canViewAny()) {
            return [];
        }

        $equipos = fn () => InstrumentoResource::getEloquentQuery()->where('activo', true);
        $enlace = fn (string $estado) => InstrumentoResource::getUrl('index', ['filters' => ['calibracion' => ['value' => $estado]]]);

        return [
            Stat::make('Calibración vigente', $equipos()->conVigencia('vigente')->count())
                ->description('Equipos de clientes en uso')
                ->color('success')
                ->icon('heroicon-o-check-badge')
                ->url($enlace('vigente')),
            Stat::make('Vencen en 30 días', $equipos()->conVigencia('por_vencer')->count())
                ->description('Para ofrecer la recalibración')
                ->color('warning')
                ->icon('heroicon-o-clock')
                ->url($enlace('por_vencer')),
            Stat::make('Calibración vencida', $equipos()->conVigencia('vencida')->count())
                ->description('Equipos de clientes en uso')
                ->color('danger')
                ->icon('heroicon-o-exclamation-triangle')
                ->url($enlace('vencida')),
        ];
    }
}
