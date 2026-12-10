<?php

namespace App\Support;

use App\Models\ClassAttendanceRecord;
use App\Models\ClassSection;
use App\Models\CourseEnrollment;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Promedios de una materia a partir de sus criterios y evaluaciones.
 *
 * - Promedio de un criterio: media de las evaluaciones del criterio (0 a 10).
 * - Parcial: promedio ponderado de los criterios, con solo las evaluaciones del parcial.
 * - Teórica y clínica: promedio ponderado de los criterios de esa modalidad.
 * - Promedio: ponderado de todos los criterios. La calificación final es el
 *   promedio redondeado según el parámetro "grades.round_final".
 *
 * Mientras se captura, una evaluación sin calificación no cuenta; para enviar
 * el acta tienen que estar todas capturadas.
 */
class GradeCalculator
{
    public readonly ClassSection $section;

    /** @var Collection<int, CourseEnrollment> */
    public readonly Collection $courses;

    public function __construct(ClassSection $section)
    {
        $this->section = $section->loadMissing(['criteria', 'evaluations', 'conditions.criterion', 'attendanceSessions:id,class_section_id']);

        $this->courses = $section->courseEnrollments()
            ->active()
            ->with([
                'student:id,people_id,registration_number',
                'student.people:id,first_name,middle_name,paternal_surname,maternal_surname',
                'scores:id,evaluation_id,course_enrollment_id,score,captured_by,updated_by,updated_at',
                'attendanceRecords:id,course_enrollment_id,status',
            ])
            ->get()
            ->sortBy(fn (CourseEnrollment $course) => mb_strtolower($course->student?->people?->full_name ?? ''))
            ->values();
    }

    public static function passingGrade(): float
    {
        return (float) Setting::get('grades.passing', 6);
    }

    public static function minAttendance(): float
    {
        return (float) Setting::get('grades.min_attendance', 80);
    }

    public static function roundFinal(float $average): float
    {
        return Setting::get('grades.round_final', true)
            ? round($average)
            : round($average, 1);
    }

    /**
     * Renglón por alumno con sus calificaciones y promedios.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(): Collection
    {
        $sessions = $this->section->attendanceSessions->count();

        return $this->courses->map(function (CourseEnrollment $course) use ($sessions) {
            $scores = $course->scores->pluck('score', 'evaluation_id')->map(fn ($score) => (float) $score);
            $average = $this->weighted($scores);
            $present = $course->attendanceRecords->whereIn('status', ClassAttendanceRecord::COUNTS_AS_PRESENT)->count();
            $attendance = $sessions ? round($present * 100 / $sessions, 1) : null;
            $unmet = $this->unmetConditions($scores, $attendance);

            return [
                'course_enrollment_id' => $course->id,
                'student_profile_id' => $course->student_profile_id,
                'registration_number' => $course->student?->registration_number,
                'name' => $course->student?->people?->full_name,
                'type' => $course->type,
                'scores' => $scores,
                'criteria' => $this->section->criteria->mapWithKeys(fn ($criterion) => [
                    $criterion->id => $this->criterionAverage($criterion->id, $scores),
                ]),
                'partials' => collect(range(1, max($this->section->partials, 1)))->mapWithKeys(fn ($partial) => [
                    $partial => $this->weighted($scores, partial: $partial),
                ]),
                'theory' => $this->weighted($scores, modality: 'teorica'),
                'clinical' => $this->weighted($scores, modality: 'clinica'),
                'average' => $average,
                // Sin derecho (SD): no cumple una condición de la materia; no lleva calificación.
                'without_right' => $unmet !== [],
                'unmet' => $unmet,
                'final' => $unmet !== [] || $average === null ? null : self::roundFinal($average),
                'missing' => $this->section->evaluations->whereNotIn('id', $scores->keys())->count(),
                'attendance' => $attendance,
            ];
        });
    }

    /** Suma de porcentajes de los criterios. */
    public function totalWeight(): float
    {
        return round((float) $this->section->criteria->sum('weight'), 2);
    }

    /**
     * Lo que impide enviar el acta.
     *
     * @return array<int, string>
     */
    public function issues(): array
    {
        $issues = [];

        if ($this->courses->isEmpty()) {
            $issues[] = 'La materia no tiene alumnos inscritos.';
        }

        if ($this->section->criteria->isEmpty()) {
            $issues[] = 'Faltan los criterios de evaluación.';
        } elseif (abs($this->totalWeight() - 100) > 0.001) {
            $issues[] = 'Los porcentajes de los criterios suman '.rtrim(rtrim(number_format($this->totalWeight(), 2), '0'), '.').' %; deben sumar 100 %.';
        }

        if ($this->section->evaluationPlan?->status !== 'aprobada') {
            $issues[] = 'Los criterios de evaluación deben estar aprobados por Secretaría Académica.';
        }

        $empty = $this->section->criteria->filter(fn ($criterion) => ! $this->section->evaluations->contains('evaluation_criterion_id', $criterion->id));

        if ($empty->isNotEmpty()) {
            $issues[] = 'Criterios sin evaluaciones: '.$empty->pluck('name')->implode(', ').'.';
        }

        // A quien queda sin derecho (SD) no se le exigen todas las calificaciones.
        $missing = $this->rows()->reject(fn ($row) => $row['without_right'])->sum('missing');

        if ($missing > 0) {
            $issues[] = "Faltan {$missing} calificaciones por capturar.";
        }

        return $issues;
    }

    /** Calificaciones finales para guardar en el historial del acta. */
    public function snapshot(): array
    {
        return $this->rows()->map(fn ($row) => [
            'course_enrollment_id' => $row['course_enrollment_id'],
            'registration_number' => $row['registration_number'],
            'name' => $row['name'],
            'average' => $row['average'],
            'final' => $row['final'],
            'without_right' => $row['without_right'],
            'unmet' => $row['unmet'],
        ])->values()->all();
    }

    /**
     * Condiciones de la materia que el alumno no cumple. Una condición de
     * asistencia sin listas registradas, o de un criterio sin calificaciones
     * todavía, no se evalúa.
     *
     * @return array<int, string>
     */
    private function unmetConditions(Collection $scores, ?float $attendance): array
    {
        $unmet = [];

        foreach ($this->section->conditions as $condition) {
            $value = match ($condition->type) {
                'asistencia' => $attendance,
                'criterio' => $condition->evaluation_criterion_id ? $this->criterionAverage($condition->evaluation_criterion_id, $scores) : null,
                'modalidad' => $this->weighted($scores, modality: $condition->modality),
                default => null,
            };

            if ($value !== null && $value < $condition->minimum) {
                $unmet[] = $condition->summary();
            }
        }

        return $unmet;
    }

    private function criterionAverage(int $criterionId, Collection $scores, ?int $partial = null): ?float
    {
        $values = $this->section->evaluations
            ->where('evaluation_criterion_id', $criterionId)
            ->when($partial, fn ($evaluations) => $evaluations->where('partial', $partial))
            ->map(fn ($evaluation) => $scores->get($evaluation->id))
            ->filter(fn ($score) => $score !== null);

        return $values->isEmpty() ? null : round($values->avg(), 2);
    }

    /** Promedio ponderado de los criterios que tienen calificaciones. */
    private function weighted(Collection $scores, ?int $partial = null, ?string $modality = null): ?float
    {
        $sum = 0.0;
        $weights = 0.0;

        foreach ($this->section->criteria as $criterion) {
            if ($modality && $criterion->modality !== $modality) {
                continue;
            }

            $average = $this->criterionAverage($criterion->id, $scores, $partial);

            if ($average === null || $criterion->weight <= 0) {
                continue;
            }

            $sum += $average * $criterion->weight;
            $weights += $criterion->weight;
        }

        return $weights > 0 ? round($sum / $weights, 2) : null;
    }
}
