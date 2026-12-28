{{--
    Marca de los paneles (manual de identidad MetroLab): logotipo completo con
    eslogan en el inicio de sesión y compacto en la barra, cada uno con su
    versión para modo oscuro.
--}}
@php($version = \App\Providers\Filament\AdminPanelProvider::esPantallaDeAcceso() ? 'metrolab-logo-completo' : 'metrolab-logo')
<img src="{{ asset("images/metrolab/{$version}.svg") }}" alt="MetroLab Confipetrol" class="h-full w-auto dark:hidden">
<img src="{{ asset("images/metrolab/{$version}-oscuro.svg") }}" alt="MetroLab Confipetrol" class="hidden h-full w-auto dark:block">
