<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Periodos de captura de calificaciones: Control Escolar los activa y
        // los cierra. Uno por periodo y parcial; sin parcial = captura final
        // (todos los parciales y envío del acta).
        Schema::create('grade_capture_windows', function (Blueprint $table) {
            $table->id();

            $table->foreignId('academic_period_id')
                ->constrained('academic_periods')
                ->cascadeOnDelete();

            $table->unsignedTinyInteger('partial')->nullable();
            $table->string('status', 20)->default('abierto'); // abierto | cerrado
            $table->dateTime('opens_at')->nullable();          // apertura programada (sin fecha = desde que se activa)
            $table->dateTime('closes_at')->nullable();         // cierre automático

            $table->dateTime('opened_at')->nullable();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['academic_period_id', 'partial']);
        });

        // Para no detener la captura en curso: el periodo vigente queda con la
        // captura final abierta. Control Escolar la cierra cuando corresponda.
        $current = DB::table('academic_periods')->where('is_current', true)->value('id');

        if ($current) {
            DB::table('grade_capture_windows')->insert([
                'academic_period_id' => $current,
                'partial' => null,
                'status' => 'abierto',
                'opened_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_capture_windows');
    }
};
