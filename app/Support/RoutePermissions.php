<?php

namespace App\Support;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

/**
 * Mapa de las rutas del panel con el permiso que exige su middleware
 * (permission:x o permission:x|y). Lo genera `php artisan routes:permissions`.
 */
class RoutePermissions
{
    public static function path(): string
    {
        return resource_path('js/lib/route-permissions.json');
    }

    /** @return list<array{0: string, 1: string, 2: string}> [métodos, patrón de la URI, permiso] */
    public static function map(): array
    {
        return collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => str_starts_with($route->getName() ?? '', 'admin.'))
            ->map(function (Route $route) {
                $permission = collect($route->gatherMiddleware())
                    ->first(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'permission:'));

                return $permission ? [
                    implode('|', array_diff($route->methods(), ['HEAD'])),
                    // admin/patients/{patient}/edit → admin/patients/*/edit
                    preg_replace('/\{[^}]+\}/', '*', $route->uri()),
                    substr($permission, strlen('permission:')),
                ] : null;
            })
            ->filter()
            ->sortBy(fn ($entry) => $entry[1].' '.$entry[0])
            ->values()
            ->all();
    }

    public static function json(): string
    {
        $lines = array_map(fn ($entry) => '    '.json_encode($entry, JSON_UNESCAPED_SLASHES), self::map());

        return "[\n".implode(",\n", $lines)."\n]\n";
    }
}
