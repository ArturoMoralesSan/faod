<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que el docente configura y Secretaría Académica aprueba:
 * - restricciones de horario: un juego por docente y semestre;
 * - criterios de evaluación: un plan por materia (criterios, parciales y condiciones).
 *
 * captura → enviada → aprobada (o devuelta a captura). Una vez aprobado queda
 * bloqueado; para cambiarlo el docente reporta el error (corrección solicitada)
 * y Secretaría Académica lo reabre o rechaza la solicitud.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_restriction_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_profile_id')->constrained('teacher_profiles')->cascadeOnDelete();
            $table->foreignId('academic_period_id')->constrained('academic_periods')->cascadeOnDelete();
            $this->approvalColumns($table);

            // Nombre corto: MySQL limita los identificadores a 64 caracteres.
            $table->unique(['teacher_profile_id', 'academic_period_id'], 'restriction_sets_teacher_period_unique');
        });

        Schema::create('evaluation_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_section_id')->unique()->constrained('class_sections')->cascadeOnDelete();
            $this->approvalColumns($table);
        });

        Schema::create('approval_events', function (Blueprint $table) {
            $table->id();
            $table->morphs('approvable');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // enviada | devuelta | aprobada | correccion_solicitada | correccion_rechazada | reabierta
            $table->string('action', 30);
            $table->text('comment')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamps();
        });

        Schema::table('teacher_availabilities', function (Blueprint $table) {
            $table->foreignId('schedule_restriction_set_id')
                ->nullable()
                ->after('teacher_profile_id')
                ->constrained('schedule_restriction_sets')
                ->cascadeOnDelete();
        });

        $this->migrateExistingData();
    }

    public function down(): void
    {
        Schema::table('teacher_availabilities', fn (Blueprint $table) => $table->dropConstrainedForeignId('schedule_restriction_set_id'));
        Schema::dropIfExists('approval_events');
        Schema::dropIfExists('evaluation_plans');
        Schema::dropIfExists('schedule_restriction_sets');
    }

    private function approvalColumns(Blueprint $table): void
    {
        // captura | enviada | aprobada | correccion_solicitada
        $table->string('status', 30)->default('captura')->index();
        $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('submitted_at')->nullable();
        $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('reviewed_at')->nullable();
        // Primera aprobación; se conserva si después se reabre.
        $table->timestamp('approved_at')->nullable();
        $table->timestamps();
    }

    /**
     * - Las restricciones que ya pidieron los docentes para un periodo se agrupan
     *   en su juego del semestre (aprobado si todas lo estaban, enviado si hay
     *   pendientes, en captura si no).
     * - Las materias que ya tienen criterios se dan por aprobadas para no
     *   detener la captura que ya está en curso.
     */
    private function migrateExistingData(): void
    {
        $now = now();

        $groups = DB::table('teacher_availabilities')
            ->whereNotNull('requested_by')
            ->whereNotNull('academic_period_id')
            ->get()
            ->groupBy(fn ($row) => $row->teacher_profile_id.'-'.$row->academic_period_id);

        foreach ($groups as $rows) {
            $statuses = $rows->pluck('status')->unique();
            $status = $statuses->every(fn ($s) => $s === 'aprobada') ? 'aprobada'
                : ($statuses->contains('pendiente_revision') ? 'enviada' : 'captura');
            $reviewed = $rows->whereNotNull('reviewed_at')->sortByDesc('reviewed_at')->first();

            $setId = DB::table('schedule_restriction_sets')->insertGetId([
                'teacher_profile_id' => $rows->first()->teacher_profile_id,
                'academic_period_id' => $rows->first()->academic_period_id,
                'status' => $status,
                'submitted_by' => $rows->first()->requested_by,
                'submitted_at' => $status === 'captura' ? null : $rows->min('created_at'),
                'reviewed_by' => $status === 'aprobada' ? $reviewed?->reviewed_by : null,
                'reviewed_at' => $status === 'aprobada' ? $reviewed?->reviewed_at : null,
                'approved_at' => $status === 'aprobada' ? ($reviewed?->reviewed_at ?? $now) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('teacher_availabilities')->whereIn('id', $rows->pluck('id'))->update([
                'schedule_restriction_set_id' => $setId,
                'status' => $status === 'aprobada' ? 'aprobada' : 'pendiente_revision',
            ]);
        }

        $sections = DB::table('evaluation_criteria')->distinct()->pluck('class_section_id');

        foreach ($sections->chunk(500) as $chunk) {
            DB::table('evaluation_plans')->insert($chunk->map(fn ($id) => [
                'class_section_id' => $id,
                'status' => 'aprobada',
                'approved_at' => $now,
                'reviewed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all());
        }
    }
};
