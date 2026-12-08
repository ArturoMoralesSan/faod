<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restricciones de los docentes:
 * - de horario: el docente las solicita y Secretaría Académica las aprueba o
 *   rechaza; solo las aprobadas cuentan al armar horarios;
 * - de evaluación: condiciones de su materia (asistencia mínima, mínimo en un
 *   criterio o en la parte clínica/teórica); quien no las cumple queda SD.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_availabilities', function (Blueprint $table) {
            // aprobada | pendiente_revision | rechazada (las registradas por administración ya están aprobadas)
            $table->string('status', 30)->default('aprobada')->after('end_time');
            $table->text('reason')->nullable()->after('status');
            $table->foreignId('requested_by')->nullable()->after('reason')->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->after('requested_by')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('review_notes')->nullable()->after('reviewed_at');

            $table->index('status');
        });

        Schema::create('evaluation_conditions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('class_section_id')
                ->constrained('class_sections')
                ->cascadeOnDelete();

            // asistencia | criterio | modalidad
            $table->string('type', 20);
            $table->foreignId('evaluation_criterion_id')
                ->nullable()
                ->constrained('evaluation_criteria')
                ->cascadeOnDelete();
            $table->string('modality', 20)->nullable();
            // Porcentaje de asistencia o calificación mínima (0 a 10).
            $table->decimal('minimum', 5, 2);
            $table->string('description')->nullable();
            $table->timestamps();
        });

        // Sin derecho (SD): no cumplió una condición de evaluación; cuenta como reprobada.
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->boolean('without_right')->default(false)->after('final_grade');
        });
    }

    public function down(): void
    {
        Schema::table('course_enrollments', fn (Blueprint $table) => $table->dropColumn('without_right'));
        Schema::dropIfExists('evaluation_conditions');

        Schema::table('teacher_availabilities', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('requested_by');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['status', 'reason', 'reviewed_at', 'review_notes']);
        });
    }
};
