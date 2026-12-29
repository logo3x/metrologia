<#
.SYNOPSIS
    Actualiza MetroLab en el servidor IIS con la última versión del repositorio.

.DESCRIPTION
    Pasos que ejecuta:
      1. Comprueba que no haya cambios locales y que exista una versión nueva.
      2. Saca una copia de seguridad de la base de datos.
      3. Pone el sitio en mantenimiento.
      4. Descarga el código y actualiza las dependencias.
      5. Compila el frontend, solo si cambió.
      6. Ejecuta las migraciones y el seeder de permisos.
      7. Regenera las cachés y quita el mantenimiento.
      8. Ejecuta la revisión del sistema.

    Si algún paso falla, el sitio queda en mantenimiento y el script muestra
    cómo volver a la versión anterior. Todo queda registrado en
    storage\logs\actualizacion-AAAAMMDD-HHMMSS.log.

.PARAMETER Rama
    Rama que se despliega. Por defecto, main.

.PARAMETER Php
    Ruta de php.exe. Por defecto, el que esté en el PATH.

.PARAMETER GrupoIIS
    Nombre del grupo de aplicaciones de IIS que se recicla al terminar,
    para descartar la caché de OPcache. Opcional; requiere ejecutar como administrador.

.PARAMETER OmitirRespaldo
    No saca la copia de seguridad de la base de datos antes de migrar.

.PARAMETER CompilarFrontend
    Compila el frontend aunque no haya cambios en él.

.PARAMETER Forzar
    Ejecuta todos los pasos aunque no haya una versión nueva.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\actualizar.ps1

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\actualizar.ps1 -Php C:\php\php.exe -GrupoIIS MetroLab
#>
[CmdletBinding()]
param(
    [string] $Rama = 'main',
    [string] $Php = 'php',
    [string] $GrupoIIS = '',
    [switch] $OmitirRespaldo,
    [switch] $CompilarFrontend,
    [switch] $Forzar
)

$ErrorActionPreference = 'Stop'
$proyecto = $PSScriptRoot
Set-Location $proyecto

function Write-Paso([string] $Texto) {
    Write-Host ''
    Write-Host "==> $Texto" -ForegroundColor Cyan
}

<#
    Ejecuta un comando externo y lanza un error si termina con un código distinto de 0.
#>
function Invoke-Comando([string] $Descripcion, [scriptblock] $Comando) {
    Write-Paso $Descripcion
    & $Comando
    if ($LASTEXITCODE -ne 0) {
        throw "Falló: $Descripcion (código $LASTEXITCODE)."
    }
}

function Invoke-Artisan([string] $Descripcion, [string[]] $Argumentos) {
    Invoke-Comando $Descripcion { & $Php artisan @Argumentos }
}

if (-not (Test-Path (Join-Path $proyecto 'artisan'))) {
    Write-Host "No se encontró artisan en $proyecto. Guarda el script en la raíz del proyecto." -ForegroundColor Red
    exit 1
}

New-Item -ItemType Directory -Force (Join-Path $proyecto 'storage\logs') | Out-Null
$registro = Join-Path $proyecto ("storage\logs\actualizacion-{0}.log" -f (Get-Date -Format 'yyyyMMdd-HHmmss'))
Start-Transcript -Path $registro | Out-Null

$commitAnterior = $null
$enMantenimiento = $false
$codigoSalida = 0

try {
    foreach ($herramienta in @($Php, 'git', 'composer', 'npm')) {
        if (-not (Get-Command $herramienta -ErrorAction SilentlyContinue)) {
            throw "No se encontró '$herramienta'. Instálalo o agrégalo al PATH."
        }
    }

    Write-Paso 'Comprobando el repositorio'
    $cambiosLocales = git status --porcelain --untracked-files=no
    if ($cambiosLocales) {
        Write-Host $cambiosLocales
        throw 'Hay archivos modificados en el servidor. Revísalos antes de actualizar (git status).'
    }

    $commitAnterior = (git rev-parse HEAD).Trim()
    Invoke-Comando "Consultando la rama $Rama en GitHub" { git fetch origin $Rama }
    $commitNuevo = (git rev-parse "origin/$Rama").Trim()

    if ($commitAnterior -eq $commitNuevo -and -not $Forzar) {
        Write-Host ''
        Write-Host "Ya está en la última versión ($($commitAnterior.Substring(0, 7))). No hay nada que actualizar." -ForegroundColor Green
        Write-Host 'Usa -Forzar para ejecutar todos los pasos de todas formas.'
        return
    }

    Write-Host ''
    Write-Host 'Cambios que se van a instalar:'
    git log --oneline "$commitAnterior..$commitNuevo"

    $archivosCambiados = @(git diff --name-only $commitAnterior $commitNuevo)
    $frontendCambio = $CompilarFrontend -or
        -not (Test-Path (Join-Path $proyecto 'public\build\manifest.json')) -or
        ($archivosCambiados | Where-Object { $_ -match '^(resources/(css|js)/|package(-lock)?\.json$|vite\.config\.js$)' })

    if (-not $OmitirRespaldo) {
        Invoke-Artisan 'Copia de seguridad de la base de datos' @('backup:run', '--only-db')
    }

    Invoke-Artisan 'Activando el modo mantenimiento' @('down', '--retry=60')
    $enMantenimiento = $true

    Invoke-Comando 'Descargando el código' { git merge --ff-only "origin/$Rama" }
    Invoke-Comando 'Instalando dependencias de PHP' { composer install --no-dev --optimize-autoloader --no-interaction }

    if ($frontendCambio) {
        Invoke-Comando 'Instalando dependencias de Node' { npm ci --no-audit --no-fund }
        Invoke-Comando 'Compilando el frontend' { npm run build }
    } else {
        Write-Paso 'El frontend no cambió: se omite la compilación'
    }

    Invoke-Artisan 'Ejecutando migraciones' @('migrate', '--force')
    Invoke-Artisan 'Actualizando roles y permisos' @('db:seed', '--class=RolesPermissionsSeeder', '--force')
    Invoke-Artisan 'Regenerando cachés de Laravel' @('optimize')
    Invoke-Artisan 'Regenerando cachés de Filament' @('filament:optimize')
    Invoke-Artisan 'Reiniciando la cola de trabajos' @('queue:restart')

    if ($GrupoIIS) {
        Invoke-Comando "Reciclando el grupo de aplicaciones $GrupoIIS" {
            & "$env:windir\System32\inetsrv\appcmd.exe" recycle apppool "/apppool.name:$GrupoIIS"
        }
    }

    Invoke-Artisan 'Quitando el modo mantenimiento' @('up')
    $enMantenimiento = $false

    Write-Paso 'Revisión del sistema'
    & $Php artisan sistema:revisar
    if ($LASTEXITCODE -ne 0) {
        Write-Host 'La revisión del sistema reportó fallas. El sitio está en línea; revisa los puntos marcados.' -ForegroundColor Yellow
        $codigoSalida = 2
    }

    Write-Host ''
    Write-Host "Actualización terminada: $($commitAnterior.Substring(0, 7)) -> $($commitNuevo.Substring(0, 7))." -ForegroundColor Green
}
catch {
    $codigoSalida = 1
    Write-Host ''
    Write-Host "ERROR: $($_.Exception.Message)" -ForegroundColor Red

    if ($enMantenimiento) {
        Write-Host ''
        Write-Host 'El sitio sigue en modo mantenimiento. Corrige el problema y vuelve a ejecutar el script,' -ForegroundColor Yellow
        Write-Host 'o regresa a la versión anterior con:' -ForegroundColor Yellow
        Write-Host "  git reset --hard $commitAnterior"
        Write-Host '  composer install --no-dev --optimize-autoloader'
        Write-Host '  npm ci; npm run build'
        Write-Host '  php artisan optimize; php artisan filament:optimize'
        Write-Host '  php artisan up'
        Write-Host 'Si alguna migración alcanzó a ejecutarse, restaura la copia de seguridad de la base de datos.' -ForegroundColor Yellow
    }
}
finally {
    Write-Host ''
    Write-Host "Registro: $registro"
    Stop-Transcript | Out-Null
}

exit $codigoSalida
