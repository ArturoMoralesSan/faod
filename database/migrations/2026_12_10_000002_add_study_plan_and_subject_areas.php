<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plan de estudios del grupo (de él salen sus materias) y áreas de
 * conocimiento de cada asignatura (para saber qué docentes pueden darla).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_groups', function (Blueprint $table) {
            $table->foreignId('study_plan_id')
                ->nullable()
                ->after('academic_period_id')
                ->constrained('study_plans')
                ->nullOnDelete();
        });

        // Grupos existentes: el plan que tienen sus alumnos en la generación
        // (de ahí se tomaban antes las materias que se ofrecían).
        DB::table('academic_groups')->whereNull('study_plan_id')->get(['id', 'cohort_id'])
            ->each(function ($group) {
                $planId = DB::table('student_enrollments')
                    ->where('cohort_id', $group->cohort_id)
                    ->whereNotNull('study_plan_id')
                    ->groupBy('study_plan_id')
                    ->orderByRaw('count(*) desc')
                    ->value('study_plan_id');

                if ($planId) {
                    DB::table('academic_groups')->where('id', $group->id)->update(['study_plan_id' => $planId]);
                }
            });

        Schema::create('knowledge_area_subject', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_area_id')->constrained('knowledge_areas')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['knowledge_area_id', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_area_subject');

        Schema::table('academic_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('study_plan_id');
        });
    }
};
