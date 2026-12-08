<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inscripción y carga académica, asistencia a clase, criterios de evaluación,
 * calificaciones y actas con su flujo de autorización.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Ventana en la que el alumno elige su grupo.
        Schema::table('academic_periods', function (Blueprint $table) {
            $table->date('enrollment_starts_at')->nullable()->after('ends_at');
            $table->date('enrollment_ends_at')->nullable()->after('enrollment_starts_at');
        });

        // Parciales de la materia (las evaluaciones se agrupan por parcial).
        Schema::table('class_sections', function (Blueprint $table) {
            $table->unsignedTinyInteger('partials')->default(2)->after('teacher_profile_id');
        });

        // Carga académica: materias que cursa cada alumno en el periodo.
        Schema::create('course_enrollments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('student_profile_id')
                ->constrained('student_profiles')
                ->cascadeOnDelete();

            $table->foreignId('class_section_id')
                ->constrained('class_sections')
                ->cascadeOnDelete();

            // ordinario (la de su grupo) | recursamiento (otra materia, alumno irregular)
            $table->string('type', 20)->default('ordinario');
            // cursando | aprobado | reprobado | baja
            $table->string('status', 20)->default('cursando');
            // Calificación final autorizada en el acta.
            $table->decimal('final_grade', 4, 1)->nullable();
            $table->timestamps();

            $table->unique(['student_profile_id', 'class_section_id'], 'course_enrollment_unique');
            $table->index('status');
        });

        // Asistencia a clase: una lista por día.
        Schema::create('class_attendance_sessions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('class_section_id')
                ->constrained('class_sections')
                ->cascadeOnDelete();

            $table->date('date');
            $table->string('topic')->nullable();

            $table->foreignId('recorded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique(['class_section_id', 'date']);
        });

        Schema::create('class_attendance_records', function (Blueprint $table) {
            $table->id();

            $table->foreignId('class_attendance_session_id')
                ->constrained('class_attendance_sessions')
                ->cascadeOnDelete();

            $table->foreignId('course_enrollment_id')
                ->constrained('course_enrollments')
                ->cascadeOnDelete();

            // presente | retardo | falta | justificada
            $table->string('status', 20)->default('presente');
            $table->timestamps();

            $table->unique(['class_attendance_session_id', 'course_enrollment_id'], 'attendance_record_unique');
        });

        // Criterios de evaluación de la materia (p. ej. Exámenes 40 %).
        Schema::create('evaluation_criteria', function (Blueprint $table) {
            $table->id();

            $table->foreignId('class_section_id')
                ->constrained('class_sections')
                ->cascadeOnDelete();

            $table->string('name');
            // teorica | clinica
            $table->string('modality', 20)->default('teorica');
            $table->decimal('weight', 5, 2);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // Evaluaciones concretas de un criterio (examen 1, práctica 3...).
        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('class_section_id')
                ->constrained('class_sections')
                ->cascadeOnDelete();

            $table->foreignId('evaluation_criterion_id')
                ->constrained('evaluation_criteria')
                ->cascadeOnDelete();

            $table->unsignedTinyInteger('partial')->default(1);
            $table->string('name');
            $table->date('applied_at')->nullable();
            $table->timestamps();
        });

        Schema::create('evaluation_scores', function (Blueprint $table) {
            $table->id();

            $table->foreignId('evaluation_id')
                ->constrained('evaluations')
                ->cascadeOnDelete();

            $table->foreignId('course_enrollment_id')
                ->constrained('course_enrollments')
                ->cascadeOnDelete();

            $table->decimal('score', 4, 2);

            // Quién la capturó y quién la cambió por última vez.
            $table->foreignId('captured_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique(['evaluation_id', 'course_enrollment_id'], 'evaluation_score_unique');
        });

        // Acta de calificaciones de la materia.
        Schema::create('grade_reports', function (Blueprint $table) {
            $table->id();

            $table->foreignId('class_section_id')
                ->unique()
                ->constrained('class_sections')
                ->cascadeOnDelete();

            // Se asigna al autorizarla por primera vez: A-AAAA-00001.
            $table->string('folio', 20)->nullable()->unique();
            // captura | enviada | autorizada | correccion_solicitada
            $table->string('status', 30)->default('captura');
            // Cuántas veces se ha autorizado (sube con cada corrección).
            $table->unsignedSmallInteger('version')->default(0);

            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('authorized_at')->nullable();

            $table->timestamps();

            $table->index('status');
        });

        // Historial de envíos, autorizaciones, devoluciones y correcciones.
        Schema::create('grade_report_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('grade_report_id')
                ->constrained('grade_reports')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // enviada | devuelta | autorizada | correccion_solicitada | correccion_rechazada | reabierta
            $table->string('action', 30);
            $table->text('comment')->nullable();
            // Calificaciones finales en ese momento: [{student, name, final}].
            $table->json('snapshot')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_report_events');
        Schema::dropIfExists('grade_reports');
        Schema::dropIfExists('evaluation_scores');
        Schema::dropIfExists('evaluations');
        Schema::dropIfExists('evaluation_criteria');
        Schema::dropIfExists('class_attendance_records');
        Schema::dropIfExists('class_attendance_sessions');
        Schema::dropIfExists('course_enrollments');

        Schema::table('class_sections', fn (Blueprint $table) => $table->dropColumn('partials'));
        Schema::table('academic_periods', fn (Blueprint $table) => $table->dropColumn(['enrollment_starts_at', 'enrollment_ends_at']));
    }
};
