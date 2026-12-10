<?php

namespace App\Console\Commands;

use App\Support\RoutePermissions;
use Illuminate\Console\Command;

/**
 * Escribe resources/js/lib/route-permissions.json: el permiso que pide cada
 * ruta del panel. El frontend lo usa para ocultar enlaces y botones que
 * terminarían en 403 (lib/permissions.ts → canVisit). Correrlo al agregar o
 * cambiar rutas; una prueba avisa si el archivo quedó desactualizado.
 */
class ExportRoutePermissions extends Command
{
    protected $signature = 'routes:permissions';

    protected $description = 'Genera el mapa ruta → permiso que usa el frontend para ocultar lo que daría 403';

    public function handle(): int
    {
        file_put_contents(RoutePermissions::path(), RoutePermissions::json());

        $this->info('Se escribió '.RoutePermissions::path());

        return self::SUCCESS;
    }
}
