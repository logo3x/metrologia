<?php

namespace App\Filament\Portal\Pages;

use Filament\Pages\Dashboard;

/** Inicio del portal: resumen de la flota y equipos por vencer. */
class Inicio extends Dashboard
{
    protected static ?string $title = 'Inicio';

    public function getSubheading(): ?string
    {
        return auth()->user()?->cliente?->nombre;
    }
}
