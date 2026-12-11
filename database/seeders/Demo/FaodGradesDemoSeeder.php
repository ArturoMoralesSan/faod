<?php

namespace Database\Seeders\Demo;

use App\Http\Controllers\Admin\EvaluationCriterionController;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\ClassAttendanceRecord;
use App\Models\ClassSection;
use App\Models\CourseEnrollment;
use App\Models\EnrollmentRequest;
use App\Models\Evaluation;
use App\Models\GradeCaptureWindow;
use App\Models\Space;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\AcademicHistory;
use App\Support\AcademicLoad;
use App\Support\ApprovalWorkflow;
use App\Support\EnrollmentCalendar;
use App\Support\GradeWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Calificaciones, inscripción en línea y restricciones de los docentes:
 *
 * - Periodo anterior: grupos con sus materias, calificaciones y actas
 *   autorizadas (da el historial, los promedios y algunos irregulares).
 * - Periodo vigente: carga académica, criterios, evaluaciones del primer y
 *   segundo parcial, listas de asistencia, condiciones (SD) y actas en todos
 *   los estados (captura, enviada, autorizada, corrección solicitada).
 * - Periodo siguiente: grupos, turnos de inscripción por promedio y
 *   solicitudes de inscripción en todos los estados con sus documentos.
 * - Criterios de evaluación aprobados por Secretaría Académica en las materias
 *   con calificaciones; en el periodo siguiente, criterios enviados, en captura
 *   y uno con error reportado.
 * - Restricciones de horario del periodo siguiente por docente, en todos los
 *   estados (en captura, enviadas, aprobadas, devueltas, error reportado).
 * - Usuarios de Control Escolar y Secretaría Académica.
 */
class FaodGradesDemoSeeder extends Seeder
{
    use DemoHelpers;

    private AcademicPeriod $period;

    private User $control;

    private User $secretaria;

    /** @var Collection<int, TeacherProfile> */
    private Collection $teachers;

    /** @var array<int, float> nivel de cada alumno (promedio esperado) */
    private array $level = [];

    public function run(): void
    {
        $this->period = AcademicPeriod::current() ?? throw new \RuntimeException('No hay periodo vigente.');
        $this->teachers = TeacherProfile::with('people.user')->get();

        $this->users();
        $this->previousPeriod();
        $this->currentPeriod();
        $this->nextPeriod();
        $this->nextPeriodCriteria();
        $this->scheduleRestrictions();
        $this->captureWindows();
    }

    /* ---------------------- Periodos de captura ---------------------- */

    /**
     * Periodo anterior: todo cerrado. Vigente: parcial 1 cerrado; parcial 2 y
     * la captura final abiertos con fecha de cierre. Siguiente: parcial 1
     * programado al mes de iniciar.
     */
    private function captureWindows(): void
    {
        $window = fn (AcademicPeriod $period, ?int $partial, array $attributes) => GradeCaptureWindow::updateOrCreate(
            ['academic_period_id' => $period->id, 'partial' => $partial],
            ['opened_by' => $this->control->id, ...$attributes],
        );

        $closed = fn (\DateTimeInterface $opened, \DateTimeInterface $closed) => [
            'status' => 'cerrado', 'opens_at' => $opened, 'opened_at' => $opened,
            'closed_at' => $closed, 'closed_by' => $this->control->id,
        ];

        $previous = AcademicPeriod::where('ends_at', '<', $this->period->starts_at)->orderByDesc('ends_at')->first();

        if ($previous) {
            $window($previous, 1, $closed($previous->starts_at->addWeeks(7), $previous->starts_at->addWeeks(8)));
            $window($previous, 2, $closed($previous->ends_at->subWeeks(4), $previous->ends_at->subWeeks(3)));
            $window($previous, null, $closed($previous->ends_at->subWeeks(2), $previous->ends_at));
        }

        $window($this->period, 1, $closed(today()->subWeeks(5)->setTime(8, 0), today()->subWeeks(4)->setTime(20, 0)));
        $window($this->period, 2, [
            'status' => 'abierto', 'opens_at' => today()->subDays(3)->setTime(8, 0), 'opened_at' => today()->subDays(3)->setTime(8, 0),
            'closes_at' => today()->addDays(10)->setTime(20, 0),
        ]);
        // Hay actas enviadas y autorizadas en el periodo vigente: la final estuvo abierta para ellas.
        $window($this->period, null, [
            'status' => 'abierto', 'opens_at' => today()->subDays(3)->setTime(8, 0), 'opened_at' => today()->subDays(3)->setTime(8, 0),
            'closes_at' => today()->addDays(17)->setTime(20, 0),
        ]);

        $next = AcademicPeriod::where('starts_at', '>', $this->period->ends_at)->orderBy('starts_at')->first();

        if ($next) {
            $window($next, 1, [
                'status' => 'abierto', 'opens_at' => $next->starts_at->addMonth()->setTime(8, 0), 'opened_at' => now(),
                'closes_at' => $next->starts_at->addMonth()->addWeek()->setTime(20, 0),
            ]);
        }
    }

    /* ------------------------------------------------------------------ */

    private function users(): void
    {
        $person = $this->makePerson('femenino', [], 35, 55);
        $this->control = $this->makeUser($person, 'faod.test', 'control_escolar');
        $person->staffProfile()->create([
            'employee_number' => 'A30101',
            'position' => 'Jefa del Departamento de Control Escolar',
            'status' => 'active',
            'hired_at' => today()->subYears(9)->toDateString(),
        ]);

        $person = $this->makePerson('masculino', [], 40, 60);
        $this->secretaria = $this->makeUser($person, 'faod.test', 'secretaria_academica');
        $person->staffProfile()->create([
            'employee_number' => 'A30102',
            'position' => 'Secretario Académico',
            'status' => 'active',
            'hired_at' => today()->subYears(6)->toDateString(),
        ]);
    }

    /* --------------------------- Periodo anterior --------------------------- */

    /**
     * Cada grupo vigente (salvo primer semestre) cursó el semestre anterior en
     * el periodo anterior: mismas personas, materias del plan, actas autorizadas.
     */
    private function previousPeriod(): void
    {
        $previous = AcademicPeriod::where('ends_at', '<', $this->period->starts_at)->orderByDesc('ends_at')->first();

        if (! $previous) {
            return;
        }

        $groups = AcademicGroup::with('cohort.academicProgram', 'students')
            ->where('academic_period_id', $this->period->id)
            ->where('period_number', '>', 1)
            ->get();

        foreach ($groups as $current) {
            $program = $current->cohort->academicProgram;
            $semester = $current->period_number - 1;

            $group = AcademicGroup::create([
                'cohort_id' => $current->cohort_id,
                'academic_period_id' => $previous->id,
                'period_number' => $semester,
                'code' => preg_replace('/-\d+/', '-'.$semester, $current->code, 1),
                'capacity' => $current->capacity,
            ]);
            $group->students()->attach($current->students->pluck('id'));

            foreach ($current->students as $student) {
                // La mayoría entre 7 y 9.8; uno de cada ~12 con problemas (reprueba algo).
                $this->level[$student->id] = $this->chance(8) ? mt_rand(45, 62) / 10 : mt_rand(70, 98) / 10;
            }

            foreach ($this->sectionsFor($group, $program->code, $semester) as $section) {
                $this->gradeSection($section, partials: 2, dates: [$previous->starts_at, $previous->ends_at]);
                $this->authorize($section, $previous->ends_at->copy()->subDays(mt_rand(1, 8)));
            }
        }
    }

    /* --------------------------- Periodo vigente --------------------------- */

    private function currentPeriod(): void
    {
        $sections = ClassSection::with('group.cohort.academicProgram', 'subject', 'teacher.people.user')
            ->whereHas('group', fn ($q) => $q->where('academic_period_id', $this->period->id))
            ->get();

        $sections->pluck('group')->unique('id')->each(fn (AcademicGroup $group) => AcademicLoad::syncGroup($group));

        // Alumnos de primer semestre (sin historial): nivel al azar.
        foreach (CourseEnrollment::whereIn('class_section_id', $sections->pluck('id'))->pluck('student_profile_id')->unique() as $id) {
            $this->level[$id] ??= $this->chance(8) ? mt_rand(45, 62) / 10 : mt_rand(70, 98) / 10;
        }

        // Licenciatura: dos parciales, el segundo a medio capturar. Las clínicas piden aprobar la parte clínica.
        foreach ($sections as $index => $section) {
            $section->conditions()->create(['type' => 'asistencia', 'minimum' => 80]);

            if (str_contains($section->subject->name, 'Clínica')) {
                $section->conditions()->create(['type' => 'modalidad', 'modality' => 'clinica', 'minimum' => 6]);
            }

            $this->gradeSection($section, partials: $index % 4 === 0 ? 2 : 1, dates: [$this->period->starts_at, today()->subDays(3)]);
        }

        // Actas en distintos estados: las primeras materias con todo capturado.
        $complete = $sections->filter(fn (ClassSection $section) => $section->group->cohort->academicProgram->code === 'LCD')->values();
        $authorized = $complete->get(0);
        $sent = $complete->get(4);
        $correction = $complete->get(8);

        foreach ([$authorized, $sent, $correction] as $section) {
            if ($section) {
                $this->completeSecondPartial($section);
            }
        }

        if ($authorized) {
            // Un alumno sin derecho por faltas.
            $course = $authorized->courseEnrollments()->first();
            ClassAttendanceRecord::where('course_enrollment_id', $course->id)->limit(4)->update(['status' => 'falta']);
            $this->authorize($authorized, today()->subDays(2));
        }

        if ($sent) {
            GradeWorkflow::submit($sent->fresh(), $this->teacherUser($sent), 'Calificaciones del semestre completas.');
        }

        // Criterios con un error reportado por el docente, esperando a Secretaría Académica.
        if ($reported = $complete->get(2)) {
            ApprovalWorkflow::requestCorrection($reported->plan(), $this->teacherUser($reported), 'Puse Trabajos en 20 % y la academia acordó 15 % con Participación en 15 %.');
        }

        if ($correction) {
            $this->authorize($correction, today()->subDays(4));
            GradeWorkflow::requestCorrection($correction->fresh(), $this->teacherUser($correction), 'Capturé mal la calificación de prácticas de un alumno.');
        }
    }

    /* --------------------------- Periodo siguiente --------------------------- */

    /**
     * Periodo siguiente con sus grupos de licenciatura y el calendario de
     * inscripción abierto: los primeros turnos ya pasaron (con solicitudes en
     * todos los estados) y un turno está abierto ahora.
     */
    private function nextPeriod(): void
    {
        $startsAt = $this->period->ends_at->copy()->addMonth()->startOfMonth()->addDays(14);
        $isA = $startsAt->month <= 6;
        $code = $startsAt->year.($isA ? '-A' : '-B');

        // El seeder base ya crea los periodos del año; si existe se reutiliza.
        $next = AcademicPeriod::firstOrCreate(['code' => $code], [
            'name' => ($isA ? 'Enero - Junio ' : 'Agosto - Diciembre ').$startsAt->year,
            'starts_at' => $startsAt->toDateString(),
            'ends_at' => $startsAt->copy()->addMonths(5)->endOfMonth()->toDateString(),
        ]);

        if ($next->groups()->exists()) {
            return;
        }

        $next->update([
            'type' => 'ordinario',
            'enrollment_starts_at' => today()->subDay()->toDateString(),
            'enrollment_ends_at' => today()->addDays(10)->toDateString(),
            'enrollment_slot_minutes' => 20,
        ]);

        $aulas = Space::where('code', 'like', 'AUL-A%')->orderBy('code')->pluck('id')->all();
        $aulaIndex = 0;
        $groups = collect();

        $current = AcademicGroup::with('cohort.academicProgram', 'students')
            ->where('academic_period_id', $this->period->id)
            ->whereHas('cohort.academicProgram', fn ($q) => $q->where('code', 'LCD'))
            ->get()
            ->groupBy('cohort_id');

        foreach ($current as $cohortGroups) {
            $semester = $cohortGroups->first()->period_number + 1;
            $students = $cohortGroups->sum(fn ($group) => $group->students->count());

            if ($semester > $cohortGroups->first()->cohort->academicProgram->total_periods) {
                continue;
            }

            // Dos grupos por semestre: el alumno elige.
            foreach (['A', 'B'] as $suffix) {
                $group = AcademicGroup::create([
                    'cohort_id' => $cohortGroups->first()->cohort_id,
                    'academic_period_id' => $next->id,
                    'period_number' => $semester,
                    'code' => "LCD-{$semester}{$suffix}",
                    'capacity' => (int) ceil($students / 2) + 3,
                ]);

                // Horario sencillo: una clase de 2 h por materia en el aula del grupo.
                $aula = $aulas[$aulaIndex++ % max(count($aulas), 1)] ?? null;

                foreach ($this->sectionsFor($group, 'LCD', $semester) as $i => $section) {
                    if ($aula) {
                        $start = ($suffix === 'A' ? 7 : 13) + 2 * intdiv($i, 5);
                        $section->schedules()->create([
                            'space_id' => $aula,
                            'day_of_week' => $i % 5 + 1,
                            'start_time' => $this->time($start),
                            'end_time' => $this->time($start + 2),
                        ]);
                    }
                }

                $groups->push($group);
            }
        }

        // Turnos por promedio: empezaron ayer a las 9 (30 alumnos por día).
        EnrollmentCalendar::generate($next, [
            'starts_on' => $this->weekday(today()->subDay())->toDateString(),
            'day_start' => '09:00',
            'day_end' => '11:00',
            'per_slot' => 5,
            'skip_weekends' => true,
        ]);

        $slots = $next->enrollmentSlots()->with('student')->orderBy('starts_at')->orderBy('position')->get();

        // Los primeros 20 ya se inscribieron.
        $statuses = [
            ...array_fill(0, 8, 'validada'),
            ...array_fill(0, 5, 'en_revision'),
            ...array_fill(0, 2, 'con_observaciones'),
            ...array_fill(0, 5, 'documentos_pendientes'),
        ];

        foreach ($slots->take(count($statuses))->values() as $i => $slot) {
            $this->enrollRequest($next, $groups, $slot->student, $statuses[$i], $slot->starts_at);
        }

        // El turno siguiente está abierto ahora mismo.
        $openAt = now()->subMinutes(5)->startOfMinute();
        $slots->slice(count($statuses), 5)->each(fn ($slot) => $slot->update(['starts_at' => $openAt]));

        $groups->each(fn (AcademicGroup $group) => AcademicLoad::syncGroup($group->fresh()));
    }

    private function enrollRequest(AcademicPeriod $period, Collection $groups, StudentProfile $student, string $status, CarbonImmutable|\DateTimeInterface $at): void
    {
        $semester = AcademicGroup::where('academic_period_id', $this->period->id)
            ->whereHas('students', fn ($q) => $q->whereKey($student->id))
            ->value('period_number') + 1;

        $options = $groups->where('period_number', $semester)->filter(fn ($group) => AcademicLoad::hasRoom($group));
        $group = $options->isEmpty() ? null : $this->pick($options->values()->all());

        if (! $group) {
            return;
        }

        $group->students()->attach($student->id);
        $owed = AcademicHistory::owedSubjects($student);
        $submitted = CarbonImmutable::instance($at)->addMinutes(mt_rand(1, 15));
        $withDocuments = $status !== 'documentos_pendientes';

        $request = EnrollmentRequest::create([
            'academic_period_id' => $period->id,
            'student_profile_id' => $student->id,
            'academic_group_id' => $group->id,
            'status' => $status,
            'owes_subjects' => $owed !== [],
            'owed_subjects_detail' => $owed ? collect($owed)->map(fn ($item) => "{$item['subject']} ({$item['attempts']} vez)")->implode(', ') : null,
            'advanced_intersemestral' => false,
            'regularized_intersemestral' => false,
            'requires_commitment' => false,
            'submitted_at' => $submitted,
            'documents_submitted_at' => $withDocuments ? $submitted->addHours(mt_rand(1, 20)) : null,
            'reviewed_by' => in_array($status, ['validada', 'con_observaciones'], true) ? $this->control->id : null,
            'reviewed_at' => in_array($status, ['validada', 'con_observaciones'], true) ? $submitted->addDay() : null,
            'review_notes' => $status === 'con_observaciones' ? 'El recibo no tiene escrito el grupo. Vuelve a subirlo.' : null,
        ]);

        // Documentos de muestra (PDF de una página).
        $documents = $withDocuments ? ['receipt', 'schedule_letter'] : ($this->chance(50) ? ['receipt'] : []);

        foreach ($documents as $document) {
            $path = "enrollment-requests/{$request->id}/{$document}.pdf";
            Storage::disk('local')->put($path, $this->samplePdf($document === 'receipt' ? 'Recibo de cuota interna' : 'Carta de aceptacion de horario'));
            $request->{EnrollmentRequest::DOCUMENTS[$document]} = $path;
        }

        $request->save();
    }

    /* ------------------------ Restricciones de horario ------------------------ */

    private function scheduleRestrictions(): void
    {
        $next = AcademicPeriod::where('starts_at', '>', $this->period->ends_at)->orderBy('starts_at')->first();

        if (! $next) {
            return;
        }

        $teachers = $this->teachers->filter(fn ($teacher) => $teacher->people?->user)->values();

        // [estado, horarios [día, de, a, motivo], comentario de Secretaría o del docente]
        $sets = [
            ['enviada', [[1, 7, 11, 'Atiendo consulta en el Hospital General por las tardes.'], [3, 7, 11, 'Atiendo consulta en el Hospital General por las tardes.']], null],
            ['enviada', [[2, 8, 12, 'Imparto clases en la Facultad de Medicina los martes y jueves por la tarde.'], [4, 8, 12, 'Imparto clases en la Facultad de Medicina los martes y jueves por la tarde.']], null],
            ['enviada', [[1, 16, 20, 'Estoy cursando el doctorado por las mañanas.'], [2, 16, 20, 'Estoy cursando el doctorado por las mañanas.'], [3, 16, 20, 'Estoy cursando el doctorado por las mañanas.']], null],
            ['aprobada', [[5, 7, 13, 'Los viernes por la tarde tengo guardia en el IMSS.']], 'Aprobada: hay grupos de viernes por la mañana.'],
            ['aprobada', [[1, 7, 15, 'Consulta privada de lunes a miércoles por la tarde.'], [2, 7, 15, 'Consulta privada de lunes a miércoles por la tarde.'], [3, 7, 15, 'Consulta privada de lunes a miércoles por la tarde.']], null],
            ['devuelta', [[4, 18, 21, 'Prefiero dar clase de noche.']], 'La Facultad no tiene grupos después de las 20:00. Ajusta tus horarios.'],
            ['correccion_solicitada', [[2, 9, 13, 'Comisión sindical los martes.']], 'Me equivoqué: la comisión es los jueves, no los martes.'],
            ['captura', [[5, 8, 12, 'Clínica particular los viernes por la tarde.']], null],
        ];

        foreach ($sets as $i => [$status, $blocks, $comment]) {
            $teacher = $teachers->get($i * 3);

            if (! $teacher) {
                break;
            }

            $user = $teacher->people->user;
            $set = $teacher->restrictionSets()->create(['academic_period_id' => $next->id, 'status' => 'captura']);

            foreach ($blocks as [$day, $from, $to, $reason]) {
                $set->blocks()->create([
                    'teacher_profile_id' => $teacher->id,
                    'academic_period_id' => $next->id,
                    'day_of_week' => $day,
                    'start_time' => $this->time($from),
                    'end_time' => $this->time($to),
                    'status' => 'pendiente_revision',
                    'reason' => $reason,
                    'requested_by' => $user->id,
                ]);
            }

            if ($status === 'captura') {
                continue;
            }

            ApprovalWorkflow::submit($set, $user);

            match ($status) {
                'aprobada' => ApprovalWorkflow::approve($set, $this->secretaria, $comment),
                'devuelta' => ApprovalWorkflow::returnToTeacher($set, $this->secretaria, $comment),
                'correccion_solicitada' => [
                    ApprovalWorkflow::approve($set, $this->secretaria),
                    ApprovalWorkflow::requestCorrection($set, $user, $comment),
                ],
                default => null,
            };
        }
    }

    /**
     * Periodo siguiente: algunos docentes ya capturaron sus criterios; unos los
     * enviaron (esperan a Secretaría Académica) y otros siguen en captura.
     */
    private function nextPeriodCriteria(): void
    {
        $sections = ClassSection::with('teacher.people.user')
            ->whereHas('group.academicPeriod', fn ($q) => $q->where('starts_at', '>', $this->period->ends_at))
            ->whereNotNull('teacher_profile_id')
            ->orderBy('id')
            ->limit(8)
            ->get();

        foreach ($sections as $index => $section) {
            foreach (EvaluationCriterionController::TEMPLATE as $sort => [$name, $modality, $weight]) {
                $section->criteria()->create(['name' => $name, 'modality' => $modality, 'weight' => $weight, 'sort' => $sort + 1]);
            }

            $section->conditions()->create(['type' => 'asistencia', 'minimum' => 80]);

            if ($index % 4 === 3) {
                continue; // en captura
            }

            ApprovalWorkflow::submit($section->plan(), $this->teacherUser($section), $index === 0 ? 'Los mismos criterios que el semestre pasado.' : null);

            if ($index === 1) {
                ApprovalWorkflow::returnToTeacher($section->plan(), $this->secretaria, 'Agrega la condición de aprobar la parte clínica, como acordó la academia.');
            }
        }
    }

    /* ------------------------------ Utilidades ------------------------------ */

    /** Materias del plan para el grupo, cada una con un docente. */
    private function sectionsFor(AcademicGroup $group, string $program, int $semester): Collection
    {
        $subjects = FaodAcademicDemoSeeder::PLANS[$program][$semester] ?? [];

        return collect($subjects)->keys()->map(function (int $index) use ($group, $program, $semester) {
            $subject = Subject::firstWhere('code', FaodAcademicDemoSeeder::subjectCode($program, $semester, $index));

            return $subject ? $group->classSections()->create([
                'subject_id' => $subject->id,
                'teacher_profile_id' => $this->pick($this->teachers->all())->id,
            ]) : null;
        })->filter()->values();
    }

    /**
     * Criterios de la plantilla, evaluaciones de los parciales indicados con sus
     * calificaciones y listas de asistencia cada semana.
     *
     * @param  array{0: \DateTimeInterface, 1: \DateTimeInterface}  $dates
     */
    private function gradeSection(ClassSection $section, int $partials, array $dates): void
    {
        AcademicLoad::syncGroup($section->group);
        $courses = $section->courseEnrollments()->get();
        $captured = $this->teacherUser($section)->id;
        [$from, $to] = [CarbonImmutable::instance($dates[0]), CarbonImmutable::instance($dates[1])];
        $span = max($from->diffInDays($to), 14);

        foreach (EvaluationCriterionController::TEMPLATE as $sort => [$name, $modality, $weight]) {
            $criterion = $section->criteria()->create(['name' => $name, 'modality' => $modality, 'weight' => $weight, 'sort' => $sort + 1]);

            for ($partial = 1; $partial <= $partials; $partial++) {
                $evaluation = $section->evaluations()->create([
                    'evaluation_criterion_id' => $criterion->id,
                    'partial' => $partial,
                    'name' => match ($name) {
                        'Exámenes' => "Examen parcial {$partial}",
                        'Prácticas' => "Prácticas parcial {$partial}",
                        'Trabajos' => "Trabajo de investigación {$partial}",
                        default => "Participación parcial {$partial}",
                    },
                    'applied_at' => $from->addDays((int) ($span * $partial / 2.2))->toDateString(),
                ]);

                $this->scoreEvaluation($evaluation, $courses, $captured);
            }
        }

        $this->approvePlan($section, $from->addDays(5));

        // Asistencia: una lista por semana (hasta 10).
        $date = $this->weekday($from->addDays(7));

        for ($n = 0; $n < 10 && $date->lessThanOrEqualTo($to); $n++, $date = $this->weekday($date->addWeek())) {
            $session = $section->attendanceSessions()->create(['date' => $date->toDateString(), 'recorded_by' => $captured]);

            foreach ($courses as $course) {
                $roll = mt_rand(1, 100);
                $session->records()->create([
                    'course_enrollment_id' => $course->id,
                    'status' => $roll <= 88 ? 'presente' : ($roll <= 93 ? 'retardo' : ($roll <= 97 ? 'falta' : 'justificada')),
                ]);
            }
        }
    }

    private function scoreEvaluation(Evaluation $evaluation, Collection $courses, int $userId): void
    {
        foreach ($courses as $course) {
            $level = $this->level[$course->student_profile_id] ?? 8.0;
            $score = max(0, min(10, round($level + mt_rand(-12, 12) / 10, 1)));

            $evaluation->scores()->create([
                'course_enrollment_id' => $course->id,
                'score' => $score,
                'captured_by' => $userId,
            ]);
        }
    }

    /** Agrega las evaluaciones del segundo parcial que falten. */
    private function completeSecondPartial(ClassSection $section): void
    {
        $courses = $section->courseEnrollments()->get();
        $user = $this->teacherUser($section)->id;

        foreach ($section->criteria()->get() as $criterion) {
            if ($section->evaluations()->where('evaluation_criterion_id', $criterion->id)->where('partial', 2)->exists()) {
                continue;
            }

            $evaluation = $section->evaluations()->create([
                'evaluation_criterion_id' => $criterion->id,
                'partial' => 2,
                'name' => "{$criterion->name} parcial 2",
                'applied_at' => today()->subDays(mt_rand(3, 10))->toDateString(),
            ]);

            $this->scoreEvaluation($evaluation, $courses, $user);
        }
    }

    /** El docente envía y Control Escolar autoriza en la fecha dada. */
    /** El docente envía los criterios y Secretaría Académica los aprueba en la fecha dada. */
    private function approvePlan(ClassSection $section, \DateTimeInterface $at): void
    {
        $plan = $section->plan();
        ApprovalWorkflow::submit($plan, $this->teacherUser($section));
        ApprovalWorkflow::approve($plan->fresh(), $this->secretaria);

        $approvedAt = CarbonImmutable::instance($at)->setTime(10, 0);
        $plan->update(['submitted_at' => $approvedAt->subDay(), 'reviewed_at' => $approvedAt, 'approved_at' => $approvedAt]);
        $plan->approvalEvents()->where('action', 'enviada')->update(['created_at' => $approvedAt->subDay(), 'updated_at' => $approvedAt->subDay()]);
        $plan->approvalEvents()->where('action', 'aprobada')->update(['created_at' => $approvedAt, 'updated_at' => $approvedAt]);
    }

    private function authorize(ClassSection $section, \DateTimeInterface $at): void
    {
        $section = $section->fresh();
        GradeWorkflow::submit($section, $this->teacherUser($section), 'Envío calificaciones finales.');
        $report = GradeWorkflow::authorize($section->fresh(), $this->control);

        $authorizedAt = CarbonImmutable::instance($at)->setTime(12, 0);
        $report->update(['submitted_at' => $authorizedAt->subDay(), 'authorized_at' => $authorizedAt]);
        $report->events()->where('action', 'enviada')->update(['created_at' => $authorizedAt->subDay(), 'updated_at' => $authorizedAt->subDay()]);
        $report->events()->where('action', 'autorizada')->update(['created_at' => $authorizedAt, 'updated_at' => $authorizedAt]);
    }

    private function teacherUser(ClassSection $section): User
    {
        return $section->teacher?->people?->user ?? $this->control;
    }

    /** PDF mínimo de una página con un texto, para los documentos de muestra. */
    private function samplePdf(string $text): string
    {
        $text = 'Documento de muestra: '.preg_replace('/[^A-Za-z0-9 .,:-]/', '', iconv('UTF-8', 'ASCII//TRANSLIT', $text) ?: $text);
        $stream = "BT /F1 18 Tf 72 720 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
