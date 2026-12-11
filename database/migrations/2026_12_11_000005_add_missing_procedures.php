<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Servicios que la Facultad publica (ujed.mx) y no estaban en el catálogo:
     * puentes fijos y porcelanas. Costos de referencia; se ajustan en el catálogo.
     */
    private const PROCEDURES = [
        ['PRO-04', 'Puente fijo (por unidad)', 'Prótesis', 2500],
        ['PRO-05', 'Corona de porcelana', 'Prótesis', 3500],
        ['PRO-06', 'Carilla de porcelana', 'Prótesis', 3000],
    ];

    public function up(): void
    {
        foreach (self::PROCEDURES as [$code, $name, $category, $cost]) {
            if (DB::table('procedures')->where('code', $code)->exists()) {
                continue;
            }

            DB::table('procedures')->insert([
                'code' => $code,
                'name' => $name,
                'category' => $category,
                'default_cost' => $cost,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('procedures')->whereIn('code', array_column(self::PROCEDURES, 0))->delete();
    }
};
