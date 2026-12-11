<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Servicios extramuros: brigadas de promoción y prevención de salud bucal
        // (pláticas en escuelas, colonias y fraccionamientos) con la Unidad Móvil Dental.
        Schema::create('outreach_brigades', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('type', 20);                 // platicas, atencion, mixta
            $table->string('status', 20)->default('programada');
            $table->date('date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('place');                    // escuela, colonia o fraccionamiento
            $table->string('municipality')->nullable();
            $table->string('audience')->nullable();     // a quién va dirigida
            $table->boolean('mobile_unit')->default(true);
            $table->foreignId('coordinator_id')->nullable()->constrained('teacher_profiles')->nullOnDelete();
            $table->unsignedInteger('people_reached')->nullable();
            $table->unsignedInteger('patients_attended')->nullable();
            $table->text('services')->nullable();       // servicios realizados
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'date']);
        });

        // Alumnos que participaron (cuenta para servicio social y prácticas).
        Schema::create('outreach_brigade_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outreach_brigade_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_profile_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['outreach_brigade_id', 'student_profile_id'], 'brigade_student_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outreach_brigade_student');
        Schema::dropIfExists('outreach_brigades');
    }
};
