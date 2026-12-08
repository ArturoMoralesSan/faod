<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Datos base del sistema: permisos, roles, menú, catálogos, configuración de
 * la institución, datos académicos y usuarios administradores. Se puede correr
 * en producción y volver a correr (no duplica).
 */
class BaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            // Acceso: permisos y roles antes del menú (los enlaces guardan permission_id).
            RolesAndPermissionsSeeder::class,
            MenuSeeder::class,

            // Datos base del sistema.
            CatalogSeeder::class,
            InstitutionSeeder::class,
            AcademicSeeder::class,

            // Usuarios al final: el de prueba necesita los roles docente y alumno.
            UserSeeder::class,
        ]);
    }
}
