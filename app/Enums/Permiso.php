<?php

namespace App\Enums;

/**
 * Permisos de la plataforma. El valor es el nombre en la tabla `permissions`.
 * Los permisos de cada módulo del laboratorio se suman aquí cuando se
 * construye el módulo.
 */
enum Permiso: string
{
    case AccederPanelAdmin = 'acceder panel admin';
    case AccederPortalClientes = 'acceder portal clientes';

    case VerUsuarios = 'ver usuarios';
    case CrearUsuarios = 'crear usuarios';
    case EditarUsuarios = 'editar usuarios';
    case EliminarUsuarios = 'eliminar usuarios';
    case GestionarRoles = 'gestionar roles';

    case VerLogsActividad = 'ver logs actividad';
    case ConfigurarSistema = 'configurar sistema';

    case VerClientes = 'ver clientes';
    case GestionarClientes = 'gestionar clientes';

    case VerInstrumentos = 'ver instrumentos';
    case GestionarInstrumentos = 'gestionar instrumentos';
    case GestionarCatalogosLaboratorio = 'gestionar catalogos laboratorio';

    case VerOrdenes = 'ver ordenes';
    case RecibirOrdenes = 'recibir ordenes';
    case CambiarEstadoOrdenes = 'cambiar estado ordenes';
    case AnularOrdenes = 'anular ordenes';

    case VerPatrones = 'ver patrones';
    case GestionarPatrones = 'gestionar patrones';
    case RegistrarCalibraciones = 'registrar calibraciones';
    case AprobarCalibraciones = 'aprobar calibraciones';

    case VerCertificados = 'ver certificados';
    case AnularCertificados = 'anular certificados';

    case GestionarEnlacesCortos = 'gestionar enlaces cortos';

    /**
     * Qué roles tienen cada permiso. super_admin los tiene todos, además de
     * pasar cualquier comprobación por `Gate::before`.
     *
     * @return array<string, list<RolSistema>>
     */
    public static function matriz(): array
    {
        $s = RolSistema::SuperAdmin;
        $a = RolSistema::Admin;
        $r = RolSistema::Recepcion;
        $m = RolSistema::Metrologo;
        $d = RolSistema::DirectorTecnico;
        $c = RolSistema::Cliente;

        return [
            self::AccederPanelAdmin->value => [$s, $a, $r, $m, $d],
            self::AccederPortalClientes->value => [$s, $c],
            // Recepción crea y edita las cuentas del portal de clientes; la
            // jerarquía de usuarios le limita a dar solo el rol Cliente.
            self::VerUsuarios->value => [$s, $a, $r],
            self::CrearUsuarios->value => [$s, $a, $r],
            self::EditarUsuarios->value => [$s, $a, $r],
            self::EliminarUsuarios->value => [$s],
            self::GestionarRoles->value => [$s],
            self::VerLogsActividad->value => [$s, $a],
            self::ConfigurarSistema->value => [$s],
            self::VerClientes->value => [$s, $a, $r, $m, $d],
            self::GestionarClientes->value => [$s, $a, $r],
            self::VerInstrumentos->value => [$s, $a, $r, $m, $d],
            self::GestionarInstrumentos->value => [$s, $a, $r],
            // Magnitudes y puntos de la inspección de recepción.
            self::GestionarCatalogosLaboratorio->value => [$s, $a],
            self::VerOrdenes->value => [$s, $a, $r, $m, $d],
            // Recibir: crear la OT, corregir la recepción y llevar cotización y facturación.
            self::RecibirOrdenes->value => [$s, $a, $r],
            self::CambiarEstadoOrdenes->value => [$s, $a, $r, $m, $d],
            self::AnularOrdenes->value => [$s, $a],
            self::VerPatrones->value => [$s, $a, $m, $d],
            self::GestionarPatrones->value => [$s, $a, $d],
            // Quien calibra nunca aprueba su propia calibración (lo impone el
            // servicio de calibraciones, también para el superadministrador).
            self::RegistrarCalibraciones->value => [$s, $m, $d],
            self::AprobarCalibraciones->value => [$s, $d],
            // Ver, descargar e imprimir etiquetas (recepción entrega los equipos).
            self::VerCertificados->value => [$s, $a, $r, $m, $d],
            // Anular es una decisión técnica: la toma el director técnico.
            self::AnularCertificados->value => [$s, $d],
            // Enlaces cortos /e/{código} para impresos, correos y afiches.
            self::GestionarEnlacesCortos->value => [$s, $a],
        ];
    }
}
