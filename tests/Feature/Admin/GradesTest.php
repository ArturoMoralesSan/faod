<?php

namespace Tests\Feature\Admin;

use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\AcademicProgram;
use App\Models\ClassSection;
use App\Models\Cohort;
use App\Models\CourseEnrollment;
use App\Models\Evaluation;
use App\Models\EvaluationCriterion;
use App\Models\People;
use App\Models\StudentEnrollment;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\AcademicLoad;
use App\Support\GradeCalculator;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Inscripción y carga académica, portal del docente, criterios, calificaciones,
 * flujo del acta, historial académico y Control Escolar.
 */
class GradesTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private Cohort $cohort;

    private AcademicGroup $group;

    private User $teacherUser;

    private TeacherProfile $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->period = AcademicPeriod::create([
            'code' => '2026-2', 'name' => 'Ago-Dic 2026',
            'starts_at' => now()->subMonth(), 'ends_at' => now()->addMonths(3), 'is_current' => true,
            'enrollment_starts_at' => today()->subDay(), 'enrollment_ends_at' => today()->addDays(5),
        ]);
        $program = AcademicProgram::create(['type' => 'licenciatura', 'code' => 'LCD', 'name' => 'Cirujano Dentista']);
        $this->cohort = Cohort::create(['academic_program_id' => $program->id, 'name' => 'Gen 2026', 'starts_at' => now()->subYear(), 'status' => 'en_curso']);
        $this->group = $this->makeGroup('1A', 2);

        $this->teacherUser = User::factory()->create()->assignRole('docente');
        $this->teacher = TeacherProfile::create([
            'people_id' => People::create(['user_id' => $this->teacherUser->id, 'first_name' => 'Laura', 'paternal_surname' => 'Docente'])->id,
            'status' => 'active',
        ]);
    }

    private function makeGroup(string $code, ?int $capacity = null): AcademicGroup
    {
        return AcademicGroup::create([
            'cohort_id' => $this->cohort->id,
            'academic_period_id' => $this->period->id,
            'period_number' => 1,
            'code' => $code,
            'capacity' => $capacity,
        ]);
    }

    private function section(string $subject = 'Anatomía', ?AcademicGroup $group = null, bool $mine = true): ClassSection
    {
        $subject = Subject::create(['code' => 'S-'.Subject::count(), 'name' => $subject, 'credits' => 8]);

        return ($group ?? $this->group)->classSections()->create([
            'subject_id' => $subject->id,
            'teacher_profile_id' => $mine ? $this->teacher->id : null,
        ]);
    }

    /** @return array{0: User, 1: StudentProfile, 2: StudentEnrollment} */
    private function student(string $name): array
    {
        $user = User::factory()->create()->assignRole('alumno');
        $profile = StudentProfile::create([
            'people_id' => People::create(['user_id' => $user->id, 'first_name' => $name, 'paternal_surname' => 'Alumno'])->id,
            'registration_number' => (string) random_int(100000, 999999),
        ]);
        $enrollment = StudentEnrollment::create([
            'student_profile_id' => $profile->id,
            'academic_program_id' => $this->cohort->academic_program_id,
            'cohort_id' => $this->cohort->id,
            'status' => 'activo',
            'started_at' => now()->subYear(),
        ]);

        return [$user, $profile, $enrollment];
    }

    /** Respuestas del formulario de inscripción. */
    private function declaration(array $overrides = []): array
    {
        return [
            'owes_subjects' => false,
            'advanced_intersemestral' => false,
            'regularized_intersemestral' => false,
            'third_opportunity' => false,
            ...$overrides,
        ];
    }

    private function controlEscolar(): User
    {
        return User::factory()->create()->assignRole('control_escolar');
    }

    /** Materia con dos criterios (teórica 60 %, clínica 40 %) y dos alumnos. */
    private function gradedSection(): array
    {
        $section = $this->section();
        [, $ana] = $this->student('Ana');
        [, $beto] = $this->student('Beto');
        $this->group->students()->attach([$ana->id, $beto->id]);
        AcademicLoad::syncGroup($this->group->fresh());

        $this->actingAs($this->teacherUser);
        $this->post(route('admin.courses.criteria.store', $section), ['name' => 'Exámenes', 'modality' => 'teorica', 'weight' => 60])->assertSessionHasNoErrors();
        $this->post(route('admin.courses.criteria.store', $section), ['name' => 'Prácticas', 'modality' => 'clinica', 'weight' => 40])->assertSessionHasNoErrors();

        [$exams, $practice] = $section->criteria()->get()->all();

        $this->post(route('admin.courses.evaluations.store', $section), ['evaluation_criterion_id' => $exams->id, 'partial' => 1, 'name' => 'Examen 1']);
        $this->post(route('admin.courses.evaluations.store', $section), ['evaluation_criterion_id' => $exams->id, 'partial' => 2, 'name' => 'Examen 2']);
        $this->post(route('admin.courses.evaluations.store', $section), ['evaluation_criterion_id' => $practice->id, 'partial' => 1, 'name' => 'Práctica 1']);

        // En orden de captura: Examen 1, Examen 2, Práctica 1.
        return [$section, $ana, $beto, $section->evaluations()->reorder('id')->get()];
    }

    private function scores(ClassSection $section, StudentProfile $student, array $values): array
    {
        $courseId = CourseEnrollment::where('class_section_id', $section->id)->where('student_profile_id', $student->id)->value('id');

        return collect($values)->map(fn ($score, $evaluationId) => [
            'evaluation_id' => $evaluationId,
            'course_enrollment_id' => $courseId,
            'score' => $score,
        ])->values()->all();
    }

    /* ------------------------------------------------------------------ */
    /* Inscripción y carga académica                                       */
    /* ------------------------------------------------------------------ */

    public function test_student_selects_a_group_and_gets_its_subjects(): void
    {
        $anatomy = $this->section('Anatomía');
        $histology = $this->section('Histología');
        [$user, $profile] = $this->student('Ana');

        $this->actingAs($user)->get(route('admin.my-enrollment.index'))->assertOk();

        $this->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasNoErrors();

        $this->assertTrue($this->group->students()->whereKey($profile->id)->exists());
        $this->assertEqualsCanonicalizing(
            [$anatomy->id, $histology->id],
            CourseEnrollment::where('student_profile_id', $profile->id)->pluck('class_section_id')->all(),
        );

        // Una materia nueva en el grupo entra a la carga de sus alumnos.
        $this->actingAs(User::factory()->create()->assignRole('SuperAdmin'));
        $subject = Subject::create(['code' => 'FIS', 'name' => 'Fisiología']);
        $this->post(route('admin.groups.sections.store', $this->group), ['subject_id' => $subject->id])->assertSessionHasNoErrors();
        $this->assertSame(3, CourseEnrollment::where('student_profile_id', $profile->id)->count());
    }

    public function test_group_capacity_is_enforced(): void
    {
        $this->section();
        [$ana] = $this->student('Ana');
        [$beto] = $this->student('Beto');
        [$carla, $carlaProfile] = $this->student('Carla');

        $this->actingAs($ana)->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasNoErrors();
        $this->actingAs($beto)->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasNoErrors();
        $this->actingAs($carla)->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasErrors('group');

        $this->assertFalse($this->group->students()->whereKey($carlaProfile->id)->exists());

        // Al asignar alumnos a mano también se respeta el cupo.
        $this->actingAs(User::factory()->create()->assignRole('SuperAdmin'))
            ->put(route('admin.groups.update', $this->group), [
                'cohort_id' => $this->cohort->id,
                'academic_period_id' => $this->period->id,
                'period_number' => 1,
                'code' => '1A',
                'capacity' => 2,
                'student_ids' => StudentProfile::pluck('id')->all(),
            ])
            ->assertSessionHasErrors('student_ids');
    }

    public function test_enrollment_is_final_and_cannot_be_repeated(): void
    {
        $this->section('Anatomía');
        $other = $this->makeGroup('1B');
        $this->section('Anatomía B', $other);
        [$user, $profile] = $this->student('Ana');

        $this->actingAs($user)->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasNoErrors();
        // Solo cuenta la primera: no se cambia de grupo.
        $this->post(route('admin.my-enrollment.select', $other), $this->declaration())->assertSessionHasErrors('group');

        $this->assertSame([$this->group->id], $profile->groups()->pluck('academic_groups.id')->all());
        $this->assertSame(1, \App\Models\EnrollmentRequest::count());
    }

    public function test_selection_requires_an_open_window(): void
    {
        $this->period->update(['enrollment_starts_at' => today()->addDays(3), 'enrollment_ends_at' => today()->addDays(9)]);
        [$user] = $this->student('Ana');

        $this->actingAs($user)->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasErrors('group');
    }

    /* ------------------------------------------------------------------ */
    /* Portal del docente y calificaciones                                 */
    /* ------------------------------------------------------------------ */

    public function test_teacher_sees_own_classes_and_only_captures_own_sections(): void
    {
        $mine = $this->section('Anatomía');
        $notMine = $this->section('Histología', mine: false);

        $this->actingAs($this->teacherUser)
            ->get(route('admin.my-classes.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('sections', 1)->where('sections.0.id', $mine->id));

        $this->get(route('admin.courses.show', $mine))->assertOk();
        $this->get(route('admin.courses.show', $notMine))->assertForbidden();
        $this->post(route('admin.courses.criteria.store', $notMine), ['name' => 'X', 'modality' => 'teorica', 'weight' => 10])->assertForbidden();

        // Un alumno no entra a las calificaciones del grupo.
        [$student] = $this->student('Ana');
        $this->actingAs($student)->get(route('admin.courses.show', $mine))->assertForbidden();
    }

    public function test_criteria_weights_cannot_exceed_100(): void
    {
        $section = $this->section();

        $this->actingAs($this->teacherUser)
            ->post(route('admin.courses.criteria.template', $section))
            ->assertSessionHasNoErrors();

        $this->assertSame(100.0, (float) $section->criteria()->sum('weight'));

        $this->post(route('admin.courses.criteria.store', $section), ['name' => 'Extra', 'modality' => 'teorica', 'weight' => 5])
            ->assertSessionHasErrors('weight');
    }

    public function test_averages_partials_and_modalities_are_calculated(): void
    {
        [$section, $ana, , $evaluations] = $this->gradedSection();
        [$exam1, $exam2, $practice] = $evaluations->all();

        $this->put(route('admin.courses.scores.update', $section), [
            'scores' => $this->scores($section, $ana, [$exam1->id => 8, $exam2->id => 10, $practice->id => 7]),
        ])->assertSessionHasNoErrors();

        $row = (new GradeCalculator($section->fresh()))->rows()->firstWhere('student_profile_id', $ana->id);

        // Exámenes = (8 + 10) / 2 = 9; Prácticas = 7. Promedio = 9 × 0.6 + 7 × 0.4 = 8.2.
        $this->assertSame(8.2, $row['average']);
        $this->assertSame(8.0, $row['final']);
        $this->assertSame(9.0, $row['theory']);
        $this->assertSame(7.0, $row['clinical']);
        // Parcial 1: exámenes 8 (60 %) y práctica 7 (40 %) = 7.6. Parcial 2: solo examen 10.
        $this->assertSame(7.6, $row['partials'][1]);
        $this->assertSame(10.0, $row['partials'][2]);
        $this->assertSame(0, $row['missing']);

        // Queda quién capturó y quién modificó.
        $score = $exam1->scores()->first();
        $this->assertSame($this->teacherUser->id, $score->captured_by);
        $this->assertNull($score->updated_by);

        $this->put(route('admin.courses.scores.update', $section), [
            'scores' => $this->scores($section, $ana, [$exam1->id => 9]),
        ]);
        $this->assertSame($this->teacherUser->id, $score->fresh()->updated_by);
        $this->assertDatabaseHas('activity_log', ['subject_type' => \App\Models\EvaluationScore::class, 'subject_id' => $score->id, 'event' => 'updated']);
    }

    public function test_scores_must_be_between_0_and_10(): void
    {
        [$section, $ana, , $evaluations] = $this->gradedSection();

        $this->put(route('admin.courses.scores.update', $section), [
            'scores' => $this->scores($section, $ana, [$evaluations[0]->id => 11]),
        ])->assertSessionHasErrors('scores.0.score');
    }

    public function test_attendance_is_recorded_and_counted(): void
    {
        [$section, $ana, $beto] = $this->gradedSection();
        $courses = CourseEnrollment::where('class_section_id', $section->id)->pluck('id', 'student_profile_id');

        $this->post(route('admin.courses.attendance.store', $section), [
            'date' => today()->toDateString(),
            'records' => [$courses[$ana->id] => 'presente', $courses[$beto->id] => 'falta'],
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.courses.attendance.store', $section), [
            'date' => today()->subDay()->toDateString(),
            'records' => [$courses[$ana->id] => 'retardo', $courses[$beto->id] => 'presente'],
        ])->assertSessionHasNoErrors();

        // Mismo día dos veces: no.
        $this->post(route('admin.courses.attendance.store', $section), [
            'date' => today()->toDateString(),
            'records' => [$courses[$ana->id] => 'presente'],
        ])->assertSessionHasErrors('date');

        $rows = (new GradeCalculator($section->fresh()))->rows()->keyBy('student_profile_id');
        $this->assertSame(100.0, $rows[$ana->id]['attendance']);
        $this->assertSame(50.0, $rows[$beto->id]['attendance']);
    }

    /* ------------------------------------------------------------------ */
    /* Flujo del acta                                                      */
    /* ------------------------------------------------------------------ */

    public function test_full_grade_report_workflow(): void
    {
        [$section, $ana, $beto, $evaluations] = $this->gradedSection();
        [$exam1, $exam2, $practice] = $evaluations->all();

        // Faltan calificaciones: no se puede enviar.
        $this->post(route('admin.courses.submit', $section))->assertSessionHasErrors('report');

        $this->put(route('admin.courses.scores.update', $section), ['scores' => [
            ...$this->scores($section, $ana, [$exam1->id => 9, $exam2->id => 9, $practice->id => 9]),
            ...$this->scores($section, $beto, [$exam1->id => 4, $exam2->id => 5, $practice->id => 6]),
        ]])->assertSessionHasNoErrors();

        $this->post(route('admin.courses.submit', $section))->assertSessionHasNoErrors();
        $this->assertSame('enviada', $section->gradeReport->status);

        // Enviada: ya no se captura.
        $this->put(route('admin.courses.scores.update', $section), [
            'scores' => $this->scores($section, $ana, [$exam1->id => 10]),
        ])->assertSessionHasErrors('report');

        // El docente no autoriza su propia acta.
        $this->post(route('admin.courses.review', $section), ['action' => 'authorize'])->assertForbidden();

        // Control Escolar la devuelve con comentario y el docente la reenvía.
        $control = $this->controlEscolar();
        $this->actingAs($control)->get(route('admin.grade-reports.index'))->assertOk();
        $this->get(route('admin.courses.show', $section))->assertOk()->assertInertia(fn ($page) => $page->where('canCapture', false)->where('canAuthorize', true));
        $this->post(route('admin.courses.review', $section), ['action' => 'return'])->assertSessionHasErrors('comment');
        $this->post(route('admin.courses.review', $section), ['action' => 'return', 'comment' => 'Revise la práctica 1'])->assertSessionHasNoErrors();
        $this->assertSame('captura', $section->gradeReport()->value('status'));

        $this->actingAs($this->teacherUser)->post(route('admin.courses.submit', $section))->assertSessionHasNoErrors();

        // Autorizada: folio, calificaciones finales y resultado en la carga del alumno.
        $this->actingAs($control)->post(route('admin.courses.review', $section), ['action' => 'authorize'])->assertSessionHasNoErrors();

        $report = $section->gradeReport()->first();
        $this->assertSame('autorizada', $report->status);
        $this->assertMatchesRegularExpression('/^A-\d{4}-00001$/', $report->folio);
        $this->assertSame(1, $report->version);
        $this->assertSame($control->id, $report->authorized_by);

        $courses = CourseEnrollment::where('class_section_id', $section->id)->get()->keyBy('student_profile_id');
        $this->assertSame('aprobado', $courses[$ana->id]->status);
        $this->assertSame(9.0, $courses[$ana->id]->final_grade);
        $this->assertSame('reprobado', $courses[$beto->id]->status);
        // Beto: exámenes 4.5 × 0.6 + 6 × 0.4 = 5.1 → 5.
        $this->assertSame(5.0, $courses[$beto->id]->final_grade);

        // Bloqueada: corrección formal. El docente la solicita y Control Escolar reabre.
        $this->actingAs($this->teacherUser);
        $this->put(route('admin.courses.scores.update', $section), [
            'scores' => $this->scores($section, $beto, [$exam1->id => 10]),
        ])->assertSessionHasErrors('report');

        $this->post(route('admin.courses.request-correction', $section), ['comment' => 'Error de captura en el examen 1 de Beto'])->assertSessionHasNoErrors();
        $this->actingAs($control)->post(route('admin.courses.review', $section), ['action' => 'reopen', 'comment' => 'Procede'])->assertSessionHasNoErrors();

        $this->actingAs($this->teacherUser);
        $this->put(route('admin.courses.scores.update', $section), [
            'scores' => $this->scores($section, $beto, [$exam1->id => 10]),
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.courses.submit', $section))->assertSessionHasNoErrors();
        $this->actingAs($control)->post(route('admin.courses.review', $section), ['action' => 'authorize'])->assertSessionHasNoErrors();

        $report->refresh();
        $this->assertSame(2, $report->version);
        $this->assertMatchesRegularExpression('/-00001$/', $report->folio, 'El folio se conserva.');
        // Beto: exámenes 7.5 × 0.6 + 6 × 0.4 = 6.9 → 7.
        $this->assertSame('aprobado', CourseEnrollment::where('class_section_id', $section->id)->where('student_profile_id', $beto->id)->value('status'));

        $this->assertSame(
            ['autorizada', 'enviada', 'reabierta', 'correccion_solicitada', 'autorizada', 'enviada', 'devuelta', 'enviada'],
            $report->events()->pluck('action')->all(),
        );
        $this->assertNotEmpty($report->events()->where('action', 'autorizada')->first()->snapshot);

        // Acta imprimible.
        $this->get(route('admin.courses.acta-pdf', $section))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    /* ------------------------------------------------------------------ */
    /* Historial académico y alumnos irregulares                           */
    /* ------------------------------------------------------------------ */

    public function test_failed_subject_makes_the_student_irregular_until_passed(): void
    {
        $section = $this->section('Anatomía');
        [$user, $profile, $enrollment] = $this->student('Ana');
        $this->group->students()->attach($profile->id);
        AcademicLoad::syncGroup($this->group->fresh());

        CourseEnrollment::where('student_profile_id', $profile->id)->update(['status' => 'reprobado', 'final_grade' => 4]);
        $this->assertTrue($profile->isIrregular());

        $control = $this->controlEscolar();
        $this->actingAs($control)
            ->get(route('admin.students.index', ['standing' => 'irregular']))
            ->assertInertia(fn ($page) => $page->has('enrollments.data', 1)->where('enrollments.data.0.standing', 'irregular'));

        // El irregular también elige grupo; la materia que adeuda la agrega Control Escolar (recursamiento en otro grupo).
        // (Simula el periodo siguiente: ya no pertenece al grupo donde reprobó.)
        $this->group->students()->detach($profile->id);
        $next = $this->makeGroup('2A');
        $this->actingAs($user)->post(route('admin.my-enrollment.select', $next), $this->declaration([
            'owes_subjects' => true, 'owed_subjects_detail' => 'Anatomía (1 vez)',
        ]))->assertSessionHasNoErrors();
        $this->assertTrue(\App\Models\EnrollmentRequest::where('student_profile_id', $profile->id)->value('owes_subjects'));

        $other = $this->makeGroup('3A');
        $retake = $other->classSections()->create(['subject_id' => $section->subject_id, 'teacher_profile_id' => $this->teacher->id]);

        $this->actingAs($control)
            ->post(route('admin.students.courses.store', $enrollment), ['class_section_id' => $retake->id, 'type' => 'recursamiento'])
            ->assertSessionHasNoErrors();

        $course = CourseEnrollment::where('class_section_id', $retake->id)->first();
        $this->assertSame('recursamiento', $course->type);

        // El docente del recursamiento ve al alumno en su lista.
        $this->assertTrue((new GradeCalculator($retake))->rows()->contains('student_profile_id', $profile->id));

        $course->update(['status' => 'aprobado', 'final_grade' => 8]);
        $this->assertFalse($profile->fresh()->isIrregular());

        // Ya la aprobó: no se vuelve a inscribir.
        $this->post(route('admin.students.courses.store', $enrollment), ['class_section_id' => $section->id, 'type' => 'recursamiento'])
            ->assertSessionHasErrors('class_section_id');

        // Kárdex en el expediente y en PDF.
        $this->get(route('admin.students.show', $enrollment))
            ->assertInertia(fn ($page) => $page
                ->where('history.summary.standing', 'regular')
                ->where('history.summary.approved', 1)
                ->where('history.summary.failed', 1));
        $this->get(route('admin.students.history-pdf', $enrollment))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // El alumno consulta el suyo.
        $this->actingAs($user)->get(route('admin.my-enrollment.history-pdf'))->assertOk();
        $this->get(route('admin.students.history-pdf', $enrollment))->assertForbidden();
    }

    public function test_section_with_grades_cannot_be_removed_from_the_group(): void
    {
        [$section, $ana, , $evaluations] = $this->gradedSection();
        $this->put(route('admin.courses.scores.update', $section), [
            'scores' => $this->scores($section, $ana, [$evaluations[0]->id => 8]),
        ]);

        $this->actingAs(User::factory()->create()->assignRole('SuperAdmin'))
            ->delete(route('admin.class-sections.destroy', $section));

        $this->assertModelExists($section);
    }

    public function test_removing_a_student_keeps_courses_with_grades_as_dropped(): void
    {
        [$section, $ana, $beto, $evaluations] = $this->gradedSection();
        $this->put(route('admin.courses.scores.update', $section), [
            'scores' => $this->scores($section, $ana, [$evaluations[0]->id => 8]),
        ]);

        $this->group->students()->detach([$ana->id, $beto->id]);
        AcademicLoad::syncGroup($this->group->fresh());

        $this->assertSame('baja', CourseEnrollment::where('student_profile_id', $ana->id)->value('status'));
        $this->assertFalse(CourseEnrollment::where('student_profile_id', $beto->id)->exists());
    }

    /* ------------------------------------------------------------------ */
    /* Inscripción en línea: turnos por promedio y documentos              */
    /* ------------------------------------------------------------------ */

    /** Alumno con calificación final autorizada (para su promedio). */
    private function graded(StudentProfile $profile, float $grade): void
    {
        $old = AcademicPeriod::create(['code' => 'OLD-'.$profile->id, 'name' => 'Anterior', 'starts_at' => now()->subYear(), 'ends_at' => now()->subMonths(7)]);
        $group = AcademicGroup::create(['cohort_id' => $this->cohort->id, 'academic_period_id' => $old->id, 'period_number' => 1, 'code' => 'G'.$profile->id]);
        $section = $this->section('Materia '.$profile->id, $group);
        CourseEnrollment::create(['student_profile_id' => $profile->id, 'class_section_id' => $section->id, 'status' => $grade >= 6 ? 'aprobado' : 'reprobado', 'final_grade' => $grade]);
    }

    public function test_enrollment_slots_are_ordered_by_average(): void
    {
        [, $ana] = $this->student('Ana');
        [, $beto] = $this->student('Beto');
        [, $carla] = $this->student('Carla');
        $this->graded($ana, 8.0);
        $this->graded($beto, 9.5);
        // Carla sin calificaciones: al final.

        $this->actingAs($this->controlEscolar())
            ->post(route('admin.enrollments.slots.generate', $this->period), [
                'starts_on' => '2026-12-07', 'day_start' => '09:00', 'day_end' => '09:40',
                'per_slot' => 1, 'slot_minutes' => 20, 'skip_weekends' => true,
            ])
            ->assertSessionHasNoErrors();

        $slots = $this->period->enrollmentSlots()->get()->keyBy('student_profile_id');

        // Beto (9.5) primero, luego Ana (8.0); Carla pasa al día siguiente porque el día termina a las 09:40.
        $this->assertSame('2026-12-07 09:00', $slots[$beto->id]->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-07 09:20', $slots[$ana->id]->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-08 09:00', $slots[$carla->id]->starts_at->format('Y-m-d H:i'));
        $this->assertSame(9.5, $slots[$beto->id]->average);

        $this->get(route('admin.enrollments.index'))->assertOk();
    }

    public function test_student_can_only_enroll_during_their_slot(): void
    {
        $this->section();
        [$user, $profile] = $this->student('Ana');
        $slot = \App\Models\EnrollmentSlot::create([
            'academic_period_id' => $this->period->id, 'student_profile_id' => $profile->id,
            'starts_at' => now()->addHour(), 'position' => 1,
        ]);

        $this->actingAs($user)->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasErrors('group');

        $slot->update(['starts_at' => now()->subMinutes(30)]);
        $this->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasErrors('group');

        $slot->update(['starts_at' => now()->subMinutes(5)]);
        $this->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasNoErrors();

        // Sin turno no se inscribe si el periodo tiene calendario.
        [$other] = $this->student('Beto');
        $this->actingAs($other)->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasErrors('group');
    }

    public function test_documents_are_uploaded_and_reviewed(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->section();
        [$user, $profile] = $this->student('Ana');

        // Dos veces reprobada la misma materia: la siguiente es tercera oportunidad.
        $this->graded($profile, 4.0);
        $failed = CourseEnrollment::where('student_profile_id', $profile->id)->first();
        $retakeGroup = AcademicGroup::create(['cohort_id' => $this->cohort->id, 'academic_period_id' => $failed->classSection->group->academic_period_id, 'period_number' => 1, 'code' => 'R1']);
        $retake = $retakeGroup->classSections()->create(['subject_id' => $failed->classSection->subject_id]);
        CourseEnrollment::create(['student_profile_id' => $profile->id, 'class_section_id' => $retake->id, 'type' => 'recursamiento', 'status' => 'reprobado', 'final_grade' => 5]);

        $this->actingAs($user)->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasNoErrors();

        $request = \App\Models\EnrollmentRequest::first();
        $this->assertTrue($request->requires_commitment);
        $this->assertSame('documentos_pendientes', $request->status);

        $this->get(route('admin.my-enrollment.schedule-letter'))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $file = fn () => \Illuminate\Http\UploadedFile::fake()->image('doc.jpg');
        $this->post(route('admin.my-enrollment.upload', 'receipt'), ['file' => $file()])->assertSessionHasNoErrors();
        $this->post(route('admin.my-enrollment.upload', 'schedule_letter'), ['file' => $file()])->assertSessionHasNoErrors();
        $this->assertSame('documentos_pendientes', $request->fresh()->status, 'Falta la carta compromiso.');
        $this->post(route('admin.my-enrollment.upload', 'commitment'), ['file' => \Illuminate\Http\UploadedFile::fake()->create('carta.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();
        $this->assertSame('en_revision', $request->fresh()->status);

        // En revisión ya no se reemplazan.
        $this->post(route('admin.my-enrollment.upload', 'receipt'), ['file' => $file()])->assertSessionHasErrors('file');

        // El alumno ve su archivo; otro alumno no.
        $this->get(route('admin.enrollment-requests.document', [$request, 'receipt']))->assertOk();
        [$other] = $this->student('Beto');
        $this->actingAs($other)->get(route('admin.enrollment-requests.document', [$request, 'receipt']))->assertForbidden();

        // Control Escolar regresa con observaciones y luego valida.
        $control = $this->controlEscolar();
        $this->actingAs($control)->get(route('admin.enrollment-requests.document', [$request, 'receipt']))->assertOk();
        $this->post(route('admin.enrollment-requests.review', $request), ['action' => 'observe'])->assertSessionHasErrors('review_notes');
        $this->post(route('admin.enrollment-requests.review', $request), ['action' => 'observe', 'review_notes' => 'El recibo no tiene el grupo'])->assertSessionHasNoErrors();
        $this->assertSame('con_observaciones', $request->fresh()->status);

        $this->actingAs($user)->post(route('admin.my-enrollment.upload', 'receipt'), ['file' => $file()])->assertSessionHasNoErrors();
        $this->assertSame('en_revision', $request->fresh()->status);

        $this->actingAs($control)->post(route('admin.enrollment-requests.review', $request), ['action' => 'validate'])->assertSessionHasNoErrors();
        $this->assertSame('validada', $request->fresh()->status);
        $this->assertSame($control->id, $request->fresh()->reviewed_by);
    }

    /* ------------------------------------------------------------------ */
    /* Restricciones: de evaluación (SD) y de horario                      */
    /* ------------------------------------------------------------------ */

    public function test_unmet_evaluation_condition_means_without_right(): void
    {
        [$section, $ana, $beto, $evaluations] = $this->gradedSection();
        [$exam1, $exam2, $practice] = $evaluations->all();
        $practiceCriterion = $practice->criterion;

        // Condición: al menos 6 en Prácticas.
        $this->post(route('admin.courses.conditions.store', $section), ['type' => 'criterio', 'evaluation_criterion_id' => $practiceCriterion->id, 'minimum' => 6])
            ->assertSessionHasNoErrors();
        $this->post(route('admin.courses.conditions.store', $section), ['type' => 'asistencia', 'minimum' => 120])
            ->assertSessionHasErrors('minimum');

        // Ana: buen promedio pero 5 en prácticas → SD. A Beto (SD también) no se le exige capturar todo.
        $this->put(route('admin.courses.scores.update', $section), ['scores' => [
            ...$this->scores($section, $ana, [$exam1->id => 10, $exam2->id => 10, $practice->id => 5]),
            ...$this->scores($section, $beto, [$practice->id => 3]),
        ]])->assertSessionHasNoErrors();

        $rows = (new GradeCalculator($section->fresh()))->rows()->keyBy('student_profile_id');
        $this->assertTrue($rows[$ana->id]['without_right']);
        $this->assertNull($rows[$ana->id]['final']);
        $this->assertSame(['Mínimo 6 en Prácticas'], $rows[$ana->id]['unmet']);

        $this->post(route('admin.courses.submit', $section))->assertSessionHasNoErrors();
        $this->actingAs($this->controlEscolar())->post(route('admin.courses.review', $section), ['action' => 'authorize'])->assertSessionHasNoErrors();

        $course = CourseEnrollment::where('class_section_id', $section->id)->where('student_profile_id', $ana->id)->first();
        $this->assertSame('reprobado', $course->status);
        $this->assertTrue($course->without_right);
        $this->assertNull($course->final_grade);

        $this->get(route('admin.courses.acta-pdf', $section))->assertOk();
    }

    public function test_schedule_restrictions_apply_only_when_approved(): void
    {
        $section = $this->section();
        $room = \App\Models\Space::create(['type' => 'aula', 'code' => 'A-1', 'name' => 'Aula 1']);

        // El docente solicita: solo lunes de 8 a 10.
        $this->actingAs($this->teacherUser)
            ->post(route('admin.my-restrictions.store'), ['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00'])
            ->assertSessionHasErrors('reason');
        $this->post(route('admin.my-restrictions.store'), ['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00', 'reason' => 'Consulta privada por la tarde'])
            ->assertSessionHasNoErrors();
        $this->get(route('admin.my-restrictions.index'))->assertOk();

        $restriction = \App\Models\TeacherAvailability::first();
        $this->assertSame('pendiente_revision', $restriction->status);

        // Pendiente: todavía no restringe el horario.
        $admin = User::factory()->create()->assignRole('SuperAdmin');
        $schedule = fn () => $this->actingAs($admin)->post(route('admin.class-schedules.store'), [
            'class_section_id' => $section->id, 'space_id' => $room->id, 'day_of_week' => 2, 'start_time' => '12:00', 'end_time' => '14:00',
        ]);
        $schedule()->assertSessionHasNoErrors();
        \App\Models\ClassSchedule::query()->delete();

        // El docente no revisa; Secretaría Académica sí.
        $this->actingAs($this->teacherUser)->put(route('admin.schedule-restrictions.review', $restriction), ['status' => 'aprobada'])->assertForbidden();

        $secretaria = User::factory()->create()->assignRole('secretaria_academica');
        $this->actingAs($secretaria)->get(route('admin.schedule-restrictions.index'))->assertOk();
        $this->put(route('admin.schedule-restrictions.review', $restriction), ['status' => 'rechazada'])->assertSessionHasErrors('review_notes');
        $this->put(route('admin.schedule-restrictions.review', $restriction), ['status' => 'aprobada'])->assertSessionHasNoErrors();
        $this->assertSame($secretaria->id, $restriction->fresh()->reviewed_by);

        // Aprobada: el martes ya no se le puede programar.
        $schedule()->assertSessionHasErrors();
    }
}
