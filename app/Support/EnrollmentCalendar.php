<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\CourseEnrollment;
use App\Models\EnrollmentSlot;
use App\Models\StudentEnrollment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Calendario de inscripciones: el mejor promedio elige grupo primero.
 *
 * Se ordena a los alumnos por promedio general (de mayor a menor; sin
 * calificaciones al final, por matrícula) y se reparten en turnos de N
 * alumnos cada X minutos, dentro del horario de atención de cada día.
 */
class EnrollmentCalendar
{
    /** Promedio general de cada alumno: todas sus calificaciones finales autorizadas. */
    public static function averages(array $studentIds): Collection
    {
        return CourseEnrollment::query()
            ->whereIn('student_profile_id', $studentIds)
            ->whereIn('status', ['aprobado', 'reprobado'])
            ->whereNotNull('final_grade')
            ->groupBy('student_profile_id')
            ->selectRaw('student_profile_id, avg(final_grade) as average')
            ->pluck('average', 'student_profile_id')
            ->map(fn ($average) => round((float) $average, 2));
    }

    /** Alumnos activos de las generaciones que tienen grupos en el periodo. */
    public static function eligibleStudents(AcademicPeriod $period): Collection
    {
        return StudentEnrollment::query()
            ->where('status', 'activo')
            ->whereIn('cohort_id', $period->groups()->select('cohort_id'))
            ->with('student:id,registration_number')
            ->get()
            ->pluck('student')
            ->filter()
            ->unique('id')
            ->values();
    }

    /**
     * Genera (o vuelve a generar) los turnos del periodo.
     *
     * @param  array{starts_on: string, day_start: string, day_end: string, per_slot: int, skip_weekends?: bool, recalculate?: bool}  $options
     */
    public static function generate(AcademicPeriod $period, array $options): int
    {
        $students = self::eligibleStudents($period);
        $system = self::averages($students->pluck('id')->all());

        // Promedios capturados a mano en los turnos actuales se conservan, salvo que se pida recalcular.
        $saved = empty($options['recalculate'])
            ? $period->enrollmentSlots()->pluck('average', 'student_profile_id')
            : collect();

        $ordered = $students
            ->map(fn ($student) => [
                'id' => $student->id,
                'registration_number' => (string) $student->registration_number,
                'average' => $saved->has($student->id) && $saved[$student->id] !== null
                    ? (float) $saved[$student->id]
                    : $system->get($student->id),
            ])
            ->sort(fn ($a, $b) => [$a['average'] === null, -($a['average'] ?? 0), $a['registration_number']]
                <=> [$b['average'] === null, -($b['average'] ?? 0), $b['registration_number']])
            ->values();

        $minutes = max($period->enrollment_slot_minutes, 1);
        $perSlot = max((int) $options['per_slot'], 1);
        [$startHour, $startMinute] = array_map('intval', explode(':', $options['day_start']));
        [$endHour, $endMinute] = array_map('intval', explode(':', $options['day_end']));

        $dayStart = fn (CarbonImmutable $day) => $day->setTime($startHour, $startMinute);
        $dayEnd = fn (CarbonImmutable $day) => $day->setTime($endHour, $endMinute);
        $skipWeekend = fn (CarbonImmutable $day) => ! empty($options['skip_weekends']) && $day->isWeekend()
            ? $day->next(CarbonImmutable::MONDAY)
            : $day;

        $time = $dayStart($skipWeekend(CarbonImmutable::parse($options['starts_on'])->startOfDay()));

        DB::transaction(function () use ($period, $ordered, $perSlot, $minutes, &$time, $dayStart, $dayEnd, $skipWeekend) {
            $period->enrollmentSlots()->delete();

            foreach ($ordered->chunk($perSlot) as $index => $chunk) {
                // Si el turno ya no cabe en el día, pasa al siguiente día hábil.
                if ($time->addMinutes($minutes)->greaterThan($dayEnd($time))) {
                    $time = $dayStart($skipWeekend($time->addDay()->startOfDay()));
                }

                foreach ($chunk as $position => $student) {
                    EnrollmentSlot::create([
                        'academic_period_id' => $period->id,
                        'student_profile_id' => $student['id'],
                        'starts_at' => $time,
                        'position' => $position + 1,
                        'average' => $student['average'],
                    ]);
                }

                $time = $time->addMinutes($minutes);
            }
        });

        return $ordered->count();
    }
}
