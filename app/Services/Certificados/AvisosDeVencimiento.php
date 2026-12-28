<?php

namespace App\Services\Certificados;

use App\Enums\RolSistema;
use App\Filament\Resources\Certificados\CertificadoResource;
use App\Mail\VencimientoDeCalibracion;
use App\Models\AvisoVencimiento;
use App\Models\Certificado;
use App\Models\User;
use App\Support\Correo;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Alertas de vencimiento de la calibración de los equipos de los clientes
 * (RF-13).
 *
 * Cada día se revisa el último certificado vigente de cada equipo activo.
 * Al llegar a uno de los umbrales configurados (por defecto 30 y 15 días
 * antes, y el día que vence) se avisa una sola vez por umbral: al cliente
 * por correo (un correo por destinatario con todos sus equipos) y al
 * personal de recepción y administración en el panel. Si un día no corre la
 * tarea, al día siguiente se envía el umbral más urgente alcanzado y los
 * anteriores quedan como enviados, para no mandar avisos viejos.
 */
class AvisosDeVencimiento
{
    /** No se avisa de equipos vencidos hace más de estos días (evita avisos viejos al empezar). */
    public const DIAS_MAXIMO_VENCIDO = 30;

    /**
     * @return array{certificados: int, correos: int, personal: int}
     */
    public function enviar(): array
    {
        $umbrales = $this->umbrales();

        if ($umbrales === []) {
            return ['certificados' => 0, 'correos' => 0, 'personal' => 0];
        }

        $pendientes = $this->certificadosPorAvisar($umbrales);

        if ($pendientes->isEmpty()) {
            return ['certificados' => 0, 'correos' => 0, 'personal' => 0];
        }

        // Agrupados por destinatario: un correo con todos sus equipos.
        $porCorreo = $pendientes->groupBy(fn (array $p) => (string) $p['correo']);
        $correos = 0;

        DB::transaction(function () use ($pendientes, $porCorreo, &$correos) {
            foreach ($pendientes as $pendiente) {
                foreach ($pendiente['umbrales'] as $dias) {
                    AvisoVencimiento::query()->create([
                        'certificado_id' => $pendiente['certificado']->getKey(),
                        'dias' => $dias,
                        'destinatarios' => array_filter([$pendiente['correo']]),
                        'enviado_at' => now(),
                    ]);
                }
            }

            if (! Correo::hayCorreoSaliente()) {
                return;
            }

            foreach ($porCorreo as $correo => $grupo) {
                if ($correo === '') {
                    continue;
                }

                Mail::to($correo)->queue(new VencimientoDeCalibracion($grupo->map(fn (array $p) => $p['certificado']->getKey())->values()->all()));
                $correos++;
            }
        });

        $personal = $this->avisarAlPersonal($pendientes->pluck('certificado'));

        return ['certificados' => $pendientes->count(), 'correos' => $correos, 'personal' => $personal];
    }

    /** @return list<int> de mayor a menor, p. ej. [30, 15, 0] */
    public function umbrales(): array
    {
        $umbrales = array_values(array_unique(array_filter(
            array_map('intval', (array) config('laboratorio.avisos_vencimiento')),
            fn (int $dias) => $dias >= 0,
        )));
        rsort($umbrales);

        return $umbrales;
    }

    /**
     * @param  list<int>  $umbrales
     * @return Collection<int, array{certificado: Certificado, correo: ?string, umbrales: list<int>}>
     */
    private function certificadosPorAvisar(array $umbrales)
    {
        return Certificado::query()
            ->porVencer(max($umbrales))
            ->whereDate('vigente_hasta', '>=', today()->subDays(self::DIAS_MAXIMO_VENCIDO))
            ->with(['avisos', 'calibracion.item.orden.contacto', 'calibracion.item.orden.cliente'])
            ->get()
            ->map(function (Certificado $certificado) use ($umbrales) {
                $restantes = (int) $certificado->diasParaVencer();
                $alcanzados = array_values(array_filter($umbrales, fn (int $dias) => $restantes <= $dias));
                $enviados = $certificado->avisos->pluck('dias')->all();
                $nuevos = array_values(array_diff($alcanzados, $enviados));

                // Solo se avisa si el umbral más urgente alcanzado no se ha enviado.
                if ($alcanzados === [] || in_array(min($alcanzados), $enviados, true)) {
                    return null;
                }

                return [
                    'certificado' => $certificado,
                    'correo' => $certificado->calibracion?->item?->orden?->correoDeAviso(),
                    'umbrales' => $nuevos,
                ];
            })
            ->filter()
            ->values();
    }

    /** @param  Collection<int, Certificado>  $certificados */
    private function avisarAlPersonal($certificados): int
    {
        $personal = User::query()
            ->where('activo', true)
            ->role([RolSistema::SuperAdmin->value, RolSistema::Admin->value, RolSistema::Recepcion->value])
            ->get();

        if ($personal->isEmpty()) {
            return 0;
        }

        $vencidos = $certificados->filter(fn (Certificado $c) => $c->diasParaVencer() < 0)->count();
        $clientes = $certificados->map(fn (Certificado $c) => $c->calibracion?->item?->orden?->cliente?->nombre)->filter()->unique();

        Notification::make()
            ->title($certificados->count().' equipos de clientes con calibración por vencer'.($vencidos > 0 ? " ({$vencidos} vencidos)" : ''))
            ->body('Se avisó a: '.$clientes->implode(', ').'. Buena ocasión para ofrecer la recalibración.')
            ->icon('heroicon-o-calendar-days')
            ->color($vencidos > 0 ? 'danger' : 'warning')
            ->actions([
                Action::make('ver')->label('Ver vencimientos')->url(CertificadoResource::getUrl('index', ['tab' => 'por_vencer'], panel: 'admin')),
            ])
            ->sendToDatabase($personal);

        return $personal->count();
    }
}
