<?php

namespace App\Support;

use App\Models\CourseEnrollment;
use App\Models\StudentProfile;
use Illuminate\Support\Collection;

/**
 * Historial académico (kárdex) del alumno: todas las materias que ha cursado,
 * por periodo, con su calificación final autorizada.
 */
class AcademicHistory
{
    /**
     * @return array{periods: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public static function for(StudentProfile $student): array
    {
        $courses = CourseEnrollment::query()
            ->where('student_profile_id', $student->id)
            ->with([
                'classSection:id,academic_group_id,subject_id,teacher_profile_id',
                'classSection.subject:id,code,name,credits',
                'classSection.group:id,code,period_number,academic_period_id',
                'classSection.group.academicPeriod:id,code,name,starts_at',
                'classSection.teacher.people:id,first_name,middle_name,paternal_surname,maternal_surname',
                'classSection.gradeReport:id,class_section_id,folio,status',
            ])
            ->get()
            ->sortBy(fn (CourseEnrollment $course) => [
                $course->classSection?->group?->academicPeriod?->starts_at?->timestamp ?? 0,
                $course->classSection?->subject?->name,
            ]);

        $periods = $courses
            ->groupBy(fn (CourseEnrollment $course) => $course->classSection?->group?->academic_period_id)
            ->map(function (Collection $items) {
                $period = $items->first()->classSection?->group?->academicPeriod;

                return [
                    'id' => $period?->id,
                    'name' => $period?->name,
                    'courses' => $items->map(fn (CourseEnrollment $course) => self::row($course))->values()->all(),
                ];
            })
            ->values()
            ->all();

        $graded = $courses->whereIn('status', ['aprobado', 'reprobado']);
        $approved = $courses->where('status', 'aprobado');

        // Materias reprobadas que todavía no aprueba.
        $approvedSubjects = $approved->map(fn ($course) => $course->classSection?->subject_id)->filter()->all();
        $pending = $courses
            ->where('status', 'reprobado')
            ->reject(fn ($course) => in_array($course->classSection?->subject_id, $approvedSubjects, true))
            ->map(fn ($course) => $course->classSection?->subject?->name)
            ->filter()
            ->unique()
            ->values();

        return [
            'periods' => $periods,
            'summary' => [
                'standing' => $pending->isEmpty() ? 'regular' : 'irregular',
                'pending_subjects' => $pending->all(),
                'approved' => $approved->count(),
                'failed' => $courses->where('status', 'reprobado')->count(),
                'in_progress' => $courses->where('status', 'cursando')->count(),
                'credits' => round((float) $approved->sum(fn ($course) => (float) $course->classSection?->subject?->credits), 2),
                // Promedio de las materias aprobadas.
                'average' => $approved->isEmpty() ? null : round($approved->avg('final_grade'), 2),
                'graded' => $graded->count(),
            ],
        ];
    }

    private static function row(CourseEnrollment $course): array
    {
        $section = $course->classSection;

        return [
            'id' => $course->id,
            'class_section_id' => $section?->id,
            'subject_code' => $section?->subject?->code,
            'subject' => $section?->subject?->name,
            'credits' => $section?->subject?->credits,
            'group' => $section?->group?->code,
            'semester' => $section?->group?->period_number,
            'teacher' => $section?->teacher?->people?->full_name,
            'type' => $course->type,
            'status' => $course->status,
            'final_grade' => $course->final_grade,
            'without_right' => $course->without_right,
            'folio' => $section?->gradeReport?->folio,
        ];
    }

    /**
     * Materias reprobadas que todavía no aprueba, con las veces que las ha
     * cursado sin aprobar. A partir de 2 reprobadas, la siguiente es la
     * tercera oportunidad.
     *
     * @return array<int, array{subject: string, attempts: int}>
     */
    public static function owedSubjects(StudentProfile $student): array
    {
        $courses = CourseEnrollment::query()
            ->where('student_profile_id', $student->id)
            ->whereIn('status', ['aprobado', 'reprobado'])
            ->with('classSection:id,subject_id', 'classSection.subject:id,name')
            ->get()
            ->groupBy(fn ($course) => $course->classSection?->subject_id);

        return $courses
            ->reject(fn ($items) => $items->contains('status', 'aprobado'))
            ->map(fn ($items) => [
                'subject' => $items->first()->classSection?->subject?->name,
                'attempts' => $items->where('status', 'reprobado')->count(),
            ])
            ->values()
            ->all();
    }

    /**
     * Materias cursadas en periodos intersemestrales, por tipo (adelanto o regularización).
     *
     * @return array<string, array<int, string>>
     */
    public static function intersemestral(StudentProfile $student): array
    {
        return CourseEnrollment::query()
            ->where('student_profile_id', $student->id)
            ->whereIn('type', ['adelanto', 'regularizacion'])
            ->where('status', '!=', 'baja')
            ->whereHas('classSection.group.academicPeriod', fn ($q) => $q->where('type', 'intersemestral'))
            ->with('classSection.subject:id,name', 'classSection.group.academicPeriod:id,name')
            ->get()
            ->groupBy('type')
            ->map(fn ($items) => $items->map(fn ($course) => $course->classSection?->subject?->name.' ('.$course->classSection?->group?->academicPeriod?->name.')')->values()->all())
            ->all();
    }
}
