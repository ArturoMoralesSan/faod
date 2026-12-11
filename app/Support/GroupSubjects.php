<?php

namespace App\Support;

use App\Models\AcademicGroup;
use App\Models\StudyPlan;
use App\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Materias de un grupo a partir del plan de estudios: las asignaturas del plan
 * que corresponden al semestre del grupo.
 */
class GroupSubjects
{
    /**
     * Asignaturas del plan para el semestre del grupo.
     *
     * @return Collection<int, Subject>
     */
    public static function fromPlan(StudyPlan $plan, int $periodNumber, bool $withOptional = true): Collection
    {
        $subjects = $plan->subjects()
            ->wherePivot('period_number', $periodNumber)
            ->where('subjects.is_active', true);

        // wherePivot va directo sobre la relación: dentro de when() se pierde.
        if (! $withOptional) {
            $subjects->wherePivot('is_required', true);
        }

        return $subjects->get(['subjects.id', 'subjects.code', 'subjects.name']);
    }

    /**
     * Agrega al grupo, sin docente, las asignaturas del plan que todavía no
     * tiene, e inscribe en ellas a sus alumnos. Devuelve cuántas agregó.
     */
    public static function load(AcademicGroup $group, bool $withOptional = false): int
    {
        if (! $group->studyPlan) {
            return 0;
        }

        $existing = $group->classSections()->pluck('subject_id');
        $missing = self::fromPlan($group->studyPlan, $group->period_number, $withOptional)
            ->reject(fn (Subject $subject) => $existing->contains($subject->id));

        if ($missing->isEmpty()) {
            return 0;
        }

        DB::transaction(function () use ($group, $missing) {
            foreach ($missing as $subject) {
                $group->classSections()->create(['subject_id' => $subject->id]);
            }

            AcademicLoad::syncGroup($group->fresh());
        });

        return $missing->count();
    }

    /**
     * Plan que se propone para un grupo sin plan: el de los alumnos inscritos en
     * la generación, o el vigente más reciente del programa.
     */
    public static function suggestedPlanId(int $cohortId): ?int
    {
        $fromStudents = DB::table('student_enrollments')
            ->where('cohort_id', $cohortId)
            ->whereNotNull('study_plan_id')
            ->groupBy('study_plan_id')
            ->orderByRaw('count(*) desc')
            ->value('study_plan_id');

        if ($fromStudents) {
            return (int) $fromStudents;
        }

        $programId = DB::table('cohorts')->where('id', $cohortId)->value('academic_program_id');

        return StudyPlan::where('academic_program_id', $programId)
            ->where('is_active', true)
            ->orderByDesc('valid_from')
            ->value('id');
    }
}
