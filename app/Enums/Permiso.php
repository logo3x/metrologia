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
        ];
    }
}
