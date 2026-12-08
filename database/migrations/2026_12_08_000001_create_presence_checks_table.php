<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Chequeo de permanencia: a una hora al azar dentro del horario de clase
        // se le manda un WhatsApp al docente para que acuda al checador escolar;
        // Secretaría Académica marca después si checó.
        Schema::create('presence_checks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('teacher_profile_id')
                ->constrained('teacher_profiles')
                ->cascadeOnDelete();

            $table->foreignId('class_section_id')
                ->nullable()
                ->constrained('class_sections')
                ->nullOnDelete();

            $table->date('date');
            $table->dateTime('scheduled_at');
            $table->string('status', 30)->default('programada');
            $table->string('phone', 20)->nullable();

            $table->dateTime('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('checked_at')->nullable(); // cuándo se capturó si checó

            $table->text('notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
            $table->index(['teacher_profile_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presence_checks');
    }
};
