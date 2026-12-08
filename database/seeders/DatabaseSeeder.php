<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Corre todo: datos base del sistema y, fuera de producción, los datos de
 * demostración.
 *
 *   php artisan migrate:fresh --seed
 *
 * Solo la base (p. ej. en producción): php artisan db:seed --class=BaseSeeder
 * Solo la demostración (sobre una base ya sembrada): php artisan db:seed --class=FaodDemoSeeder
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(BaseSeeder::class);

        // La demostración sí necesita los eventos de los modelos (folios, bitácora, tokens QR).
        if (! app()->environment('production')) {
            $this->call(FaodDemoSeeder::class);
        }
    }
}
