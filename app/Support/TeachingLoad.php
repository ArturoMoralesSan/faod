<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\ClassSchedule;
use App\Models\ClassSection;
use App\Models\ClinicalSession;
use App\Models\CourseEnrollment;
use App\Models\TeacherAvailability;
use App\Models\TeacherProfile;
use Illuminate\Support\Collection;

/**
 * Carga horaria de un docente en un periodo: sus clases de la semana, horas
 * por materia y por día, alumnos y la supervisión clínica del periodo.
 */
class TeachingLoad
{
    /** @var Collection<int, ClassSection> */
    private Collection $sections;

    public function __construct(private TeacherProfile $teacher, private ?AcademicPeriod $period)
    {
        $this->sections = $period
            ? ClassSection::query()
                ->where('teacher_profile_id', $teacher->id)
                ->whereHas('group', fn ($q) => $q->where('academic_period_id', $period->id))
                ->with([
                    'subject:id,code,name,theory_hours,practice_hours',
                    'group:id,code,period_number,cohort_id',
                    'group.cohort.academicProgram:id,name,code',
                    'schedules.space:id,code,name',
                ])
                ->withCount(['courseEnrollments' => fn ($q) => $q->active()])
                ->get()
                ->sortBy(fn (ClassSection $section) => [$section->group?->code, $section->subject?->name])
                ->values()
            : collect();
    }

    /** Minutos entre dos horas "HH:MM[:SS]". */
    public static function minutes(string $start, string $end): int
    {
        [$sh, $sm] = array_map('intval', explode(':', $start));
        [$eh, $em] = array_map('intval', explode(':', $end));

        return max(0, ($eh * 60 + $em) - ($sh * 60 + $sm));
    }

    public static function hours(int $minutes): float
    {
        return round($minutes / 60, 2);
    }

    /** Una fila por materia y grupo, con sus horas de la semana. */
    public function sections(): Collection
    {
        return $this->sections->map(function (ClassSection $section) {
            $minutes = $section->schedules->sum(fn (ClassSchedule $s) => self::minutes($s->start_time, $s->end_time));

            return [
                'id' => $section->id,
                'subject' => $section->subject?->only('id', 'code', 'name', 'theory_hours', 'practice_hours'),
                'group' => $section->group?->code,
                'semester' => $section->group?->period_number,
                'program' => $section->group?->cohort?->academicProgram?->name,
                'students' => $section->course_enrollments_count,
                'weekly_hours' => self::hours($minutes),
                'schedules' => $section->schedules->map(fn (ClassSchedule $s) => [
                    'id' => $s->id,
                    'day_of_week' => $s->day_of_week,
                    'start_time' => substr($s->start_time, 0, 5),
                    'end_time' => substr($s->end_time, 0, 5),
                    'hours' => self::hours(self::minutes($s->start_time, $s->end_time)),
                    'space' => $s->space?->code,
                ])->values(),
            ];
        });
    }

    /** Horas, entrada y salida de cada día con clases (1 = lunes). */
    public function days(): Collection
    {
        return $this->sections
            ->flatMap->schedules
            ->groupBy('day_of_week')
            ->map(fn (Collection $schedules, int $day) => [
                'day_of_week' => $day,
                'hours' => self::hours($schedules->sum(fn (ClassSchedule $s) => self::minutes($s->start_time, $s->end_time))),
                'classes' => $schedules->count(),
                'from' => substr($schedules->min('start_time'), 0, 5),
                'to' => substr($schedules->max('end_time'), 0, 5),
            ])
            ->sortKeys()
            ->values();
    }

    public function summary(): array
    {
        $sections = $this->sections();
        $sessions = $this->clinicalSessions();

        return [
            'weekly_hours' => round((float) $sections->sum('weekly_hours'), 2),
            'subjects' => $sections->pluck('subject.id')->unique()->count(),
            'sections' => $sections->count(),
            'groups' => $sections->pluck('group')->unique()->count(),
            // Alumnos distintos (uno puede llevar dos materias con el mismo docente).
            'students' => $this->sections->isEmpty() ? 0 : CourseEnrollment::query()
                ->active()
                ->whereIn('class_section_id', $this->sections->pluck('id'))
                ->distinct()
                ->count('student_profile_id'),
            'days' => $this->days()->count(),
            'clinical_sessions' => $sessions->count(),
            'clinical_hours' => self::hours($sessions->sum(fn ($s) => self::minutes($s->start_time, $s->end_time))),
        ];
    }

    /** Sesiones clínicas que supervisa dentro del periodo (sin las canceladas). */
    public function clinicalSessions(): Collection
    {
        if (! $this->period?->starts_at || ! $this->period->ends_at) {
            return collect();
        }

        return ClinicalSession::query()
            ->where('supervisor_id', $this->teacher->id)
            ->where('status', '!=', 'cancelada')
            ->whereBetween('date', [$this->period->starts_at->toDateString(), $this->period->ends_at->toDateString()])
            ->get(['id', 'date', 'start_time', 'end_time', 'status']);
    }

    /** Horarios disponibles aprobados para el periodo (restricciones de horario). */
    public function approvedAvailability(): Collection
    {
        return TeacherAvailability::blocksFor($this->teacher->id, $this->period?->id) ?? collect();
    }
}
