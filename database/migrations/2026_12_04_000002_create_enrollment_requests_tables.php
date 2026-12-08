<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inscripción en línea (sustituye al formulario de Google): turnos por
 * promedio, solicitud con declaraciones y documentos, y periodos intersemestrales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_periods', function (Blueprint $table) {
            // ordinario | intersemestral
            $table->string('type', 20)->default('ordinario')->after('name');
            // Duración de cada turno de inscripción.
            $table->unsignedSmallInteger('enrollment_slot_minutes')->default(20)->after('enrollment_ends_at');
        });

        // Calendario de inscripciones: hora en que cada alumno elige grupo.
        Schema::create('enrollment_slots', function (Blueprint $table) {
            $table->id();

            $table->foreignId('academic_period_id')
                ->constrained('academic_periods')
                ->cascadeOnDelete();

            $table->foreignId('student_profile_id')
                ->constrained('student_profiles')
                ->cascadeOnDelete();

            $table->dateTime('starts_at');
            $table->unsignedInteger('position');
            // Promedio con el que se ordenó (editable por Control Escolar).
            $table->decimal('average', 4, 2)->nullable();
            $table->timestamps();

            $table->unique(['academic_period_id', 'student_profile_id'], 'enrollment_slot_unique');
            $table->index('starts_at');
        });

        // Solicitud de inscripción: grupo elegido, declaraciones y documentos.
        Schema::create('enrollment_requests', function (Blueprint $table) {
            $table->id();

            $table->foreignId('academic_period_id')
                ->constrained('academic_periods')
                ->cascadeOnDelete();

            $table->foreignId('student_profile_id')
                ->constrained('student_profiles')
                ->cascadeOnDelete();

            $table->foreignId('academic_group_id')
                ->nullable()
                ->constrained('academic_groups')
                ->nullOnDelete();

            // documentos_pendientes | en_revision | validada | con_observaciones
            $table->string('status', 30)->default('documentos_pendientes');

            $table->boolean('owes_subjects')->default(false);
            $table->text('owed_subjects_detail')->nullable();
            $table->boolean('advanced_intersemestral')->default(false);
            $table->text('advanced_detail')->nullable();
            $table->boolean('regularized_intersemestral')->default(false);
            $table->text('regularized_detail')->nullable();
            // Tercera oportunidad en alguna materia: exige carta compromiso.
            $table->boolean('requires_commitment')->default(false);

            // Documentos (disco privado).
            $table->string('receipt_path')->nullable();
            $table->string('schedule_letter_path')->nullable();
            $table->string('commitment_path')->nullable();

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('documents_submitted_at')->nullable();

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();

            $table->timestamps();

            $table->unique(['academic_period_id', 'student_profile_id'], 'enrollment_request_unique');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_requests');
        Schema::dropIfExists('enrollment_slots');

        Schema::table('academic_periods', fn (Blueprint $table) => $table->dropColumn(['type', 'enrollment_slot_minutes']));
    }
};
