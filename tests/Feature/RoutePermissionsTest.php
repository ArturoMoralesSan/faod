<?php

namespace Tests\Feature;

use App\Support\RoutePermissions;
use Tests\TestCase;

/**
 * El frontend oculta enlaces y botones según resources/js/lib/route-permissions.json.
 * Si se agrega o cambia una ruta, hay que regenerarlo: php artisan routes:permissions
 */
class RoutePermissionsTest extends TestCase
{
    public function test_route_permissions_file_is_up_to_date(): void
    {
        $this->assertSame(
            RoutePermissions::json(),
            str_replace("\r\n", "\n", (string) file_get_contents(RoutePermissions::path())),
            'resources/js/lib/route-permissions.json está desactualizado: corre php artisan routes:permissions',
        );
    }

    public function test_map_includes_permissions_of_resource_routes(): void
    {
        $map = collect(RoutePermissions::map())->mapWithKeys(fn ($entry) => [$entry[0].' '.$entry[1] => $entry[2]]);

        $this->assertSame('patients.view', $map['GET admin/patients']);
        $this->assertSame('patients.edit', $map['GET admin/patients/*/edit']);
        $this->assertSame('patients.delete', $map['DELETE admin/patients/*']);
        $this->assertSame('grades.capture|grades.view', $map['GET admin/courses/*']);
    }
}
