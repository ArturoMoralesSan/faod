<?php

namespace Tests\Feature\Admin;

use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\AcademicProgram;
use App\Models\ClassSchedule;
use App\Models\ClassSection;
use App\Models\Cohort;
use App\Models\CourseEnrollment;
use App\Models\EnrollmentRequest;
use App\Models\EnrollmentSlot;
use App\Models\EvaluationCriterion;
use App\Models\EvaluationScore;
use App\Models\GradeCaptureWindow;
use App\Models\People;
use App\Models\ScheduleRestrictionSet;
use App\Models\Space;
use App\Models\StudentEnrollment;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\AcademicLoad;
use App\Support\GradeCalculator;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

        // Captura final abierta: las pruebas de captura no dependen del periodo de captura.
        $this->finalCapture = GradeCaptureWindow::create(['academic_period_id' => $this->period->id, 'partial' => null, 'status' => 'abierto']);
    }

    private GradeCaptureWindow $finalCapture;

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
    /** @param  (callable(ClassSection, EvaluationCriterion, EvaluationCriterion): void)|null  $configure  antes de aprobar los criterios */
    private function gradedSection(?callable $configure = null): array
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

        if ($configure) {
            $configure($section, $exams, $practice);
        }

        $this->approvePlan($section);

        $this->post(route('admin.courses.evaluations.store', $section), ['evaluation_criterion_id' => $exams->id, 'partial' => 1, 'name' => 'Examen 1']);
        $this->post(route('admin.courses.evaluations.store', $section), ['evaluation_criterion_id' => $exams->id, 'partial' => 2, 'name' => 'Examen 2']);
        $this->post(route('admin.courses.evaluations.store', $section), ['evaluation_criterion_id' => $practice->id, 'partial' => 1, 'name' => 'Práctica 1']);

        // En orden de captura: Examen 1, Examen 2, Práctica 1.
        return [$section, $ana, $beto, $section->evaluations()->reorder('id')->get()];
    }

    private function secretaria(): User
    {
        return User::factory()->create()->assignRole('secretaria_academica');
    }

    /** El docente envía los criterios y Secretaría Académica los aprueba. */
    private function approvePlan(ClassSection $section): void
    {
        $this->actingAs($this->teacherUser)->post(route('admin.courses.plan.submit', $section))->assertSessionHasNoErrors();
        $this->actingAs($this->secretaria())->post(route('admin.courses.plan.review', $section), ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser);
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
    /* Inscripción y carga académica */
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
        $this->assertSame(1, EnrollmentRequest::count());
    }

    public function test_selection_requires_an_open_window(): void
    {
        $this->period->update(['enrollment_starts_at' => today()->addDays(3), 'enrollment_ends_at' => today()->addDays(9)]);
        [$user] = $this->student('Ana');

        $this->actingAs($user)->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasErrors('group');
    }

    /* ------------------------------------------------------------------ */
    /* Portal del docente y calificaciones */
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
        $this->assertDatabaseHas('activity_log', ['subject_type' => EvaluationScore::class, 'subject_id' => $score->id, 'event' => 'updated']);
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
    /* Flujo del acta */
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
    /* Historial académico y alumnos irregulares */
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
        $this->assertTrue(EnrollmentRequest::where('student_profile_id', $profile->id)->value('owes_subjects'));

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
    /* Inscripción en línea: turnos por promedio y documentos */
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
        $slot = EnrollmentSlot::create([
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
        Storage::fake('local');
        $this->section();
        [$user, $profile] = $this->student('Ana');

        // Dos veces reprobada la misma materia: la siguiente es tercera oportunidad.
        $this->graded($profile, 4.0);
        $failed = CourseEnrollment::where('student_profile_id', $profile->id)->first();
        $retakeGroup = AcademicGroup::create(['cohort_id' => $this->cohort->id, 'academic_period_id' => $failed->classSection->group->academic_period_id, 'period_number' => 1, 'code' => 'R1']);
        $retake = $retakeGroup->classSections()->create(['subject_id' => $failed->classSection->subject_id]);
        CourseEnrollment::create(['student_profile_id' => $profile->id, 'class_section_id' => $retake->id, 'type' => 'recursamiento', 'status' => 'reprobado', 'final_grade' => 5]);

        $this->actingAs($user)->post(route('admin.my-enrollment.select', $this->group), $this->declaration())->assertSessionHasNoErrors();

        $request = EnrollmentRequest::first();
        $this->assertTrue($request->requires_commitment);
        $this->assertSame('documentos_pendientes', $request->status);

        $this->get(route('admin.my-enrollment.schedule-letter'))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $file = fn () => UploadedFile::fake()->image('doc.jpg');
        $this->post(route('admin.my-enrollment.upload', 'receipt'), ['file' => $file()])->assertSessionHasNoErrors();
        $this->post(route('admin.my-enrollment.upload', 'schedule_letter'), ['file' => $file()])->assertSessionHasNoErrors();
        $this->assertSame('documentos_pendientes', $request->fresh()->status, 'Falta la carta compromiso.');
        $this->post(route('admin.my-enrollment.upload', 'commitment'), ['file' => UploadedFile::fake()->create('carta.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();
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

        // Aprobar exige el folio del ticket o ficha pagada.
        $this->actingAs($control)->post(route('admin.enrollment-requests.review', $request), ['action' => 'validate'])
            ->assertSessionHasErrors(['payment_reference', 'payment_date']);
        $this->assertSame('en_revision', $request->fresh()->status);
        $this->post(route('admin.enrollment-requests.review', $request), ['action' => 'validate', 'payment_reference' => 'F-1001', 'payment_date' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('payment_date');

        $this->post(route('admin.enrollment-requests.review', $request), [
            'action' => 'validate', 'payment_reference' => ' F-1001 ', 'payment_date' => now()->toDateString(), 'payment_amount' => 1500,
        ])->assertSessionHasNoErrors();
        $request->refresh();
        $this->assertSame('validada', $request->status);
        $this->assertSame($control->id, $request->reviewed_by);
        $this->assertSame('F-1001', $request->payment_reference);
        $this->assertSame('1500.00', $request->payment_amount);

        // El mismo folio no se puede usar en otra inscripción del periodo.
        $other = EnrollmentRequest::create([
            'academic_period_id' => $request->academic_period_id, 'student_profile_id' => $this->student('Beto')[1]->id,
            'status' => 'en_revision',
        ]);
        $this->post(route('admin.enrollment-requests.review', $other), ['action' => 'validate', 'payment_reference' => 'F-1001', 'payment_date' => now()->toDateString()])
            ->assertSessionHasErrors('payment_reference');
    }

    /* ------------------------------------------------------------------ */
    /* Restricciones: de evaluación (SD) y de horario */
    /* ------------------------------------------------------------------ */

    public function test_unmet_evaluation_condition_means_without_right(): void
    {
        // Condición (antes de enviar los criterios): al menos 6 en Prácticas.
        [$section, $ana, $beto, $evaluations] = $this->gradedSection(function (ClassSection $section, $exams, EvaluationCriterion $practice) {
            $this->post(route('admin.courses.conditions.store', $section), ['type' => 'criterio', 'evaluation_criterion_id' => $practice->id, 'minimum' => 6])
                ->assertSessionHasNoErrors();
            $this->post(route('admin.courses.conditions.store', $section), ['type' => 'asistencia', 'minimum' => 120])
                ->assertSessionHasErrors('minimum');
        });
        [$exam1, $exam2, $practice] = $evaluations->all();

        // Aprobadas, las condiciones ya no cambian.
        $this->post(route('admin.courses.conditions.store', $section), ['type' => 'asistencia', 'minimum' => 80])
            ->assertSessionHasErrors('approval');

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

    public function test_schedule_restrictions_are_loaded_per_semester_and_apply_only_when_approved(): void
    {
        $section = $this->section();
        $room = Space::create(['type' => 'aula', 'code' => 'A-1', 'name' => 'Aula 1']);
        $block = ['academic_period_id' => $this->period->id, 'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00'];

        // El docente carga sus horarios del semestre: el motivo es obligatorio y no se enciman.
        $this->actingAs($this->teacherUser)->post(route('admin.my-restrictions.store'), $block)->assertSessionHasErrors('reason');
        $this->post(route('admin.my-restrictions.store'), [...$block, 'reason' => 'Consulta privada por la tarde'])->assertSessionHasNoErrors();
        $this->post(route('admin.my-restrictions.store'), [...$block, 'start_time' => '09:00', 'end_time' => '11:00', 'reason' => 'X'])
            ->assertSessionHasErrors('start_time');
        $this->post(route('admin.my-restrictions.store'), [...$block, 'start_time' => '10:00', 'end_time' => '12:00', 'reason' => 'Seguido'])
            ->assertSessionHasNoErrors();
        $this->get(route('admin.my-restrictions.index'))->assertOk();

        $set = ScheduleRestrictionSet::firstOrFail();
        $this->assertSame('captura', $set->status);
        $this->assertCount(2, $set->blocks);

        // Sin aprobar todavía no restringe el horario.
        $admin = User::factory()->create()->assignRole('SuperAdmin');
        $schedule = fn () => $this->actingAs($admin)->post(route('admin.class-schedules.store'), [
            'class_section_id' => $section->id, 'space_id' => $room->id, 'day_of_week' => 2, 'start_time' => '12:00', 'end_time' => '14:00',
        ]);
        $schedule()->assertSessionHasNoErrors();
        ClassSchedule::query()->delete();

        // Enviado: el docente ya no lo modifica.
        $this->actingAs($this->teacherUser)->post(route('admin.restriction-sets.submit', $set))->assertSessionHasNoErrors();
        $this->post(route('admin.my-restrictions.store'), [...$block, 'day_of_week' => 3, 'reason' => 'Otro'])->assertSessionHasErrors('approval');
        $this->delete(route('admin.my-restrictions.destroy', $set->blocks->first()))->assertSessionHasErrors('approval');

        // El docente no revisa; Secretaría Académica sí.
        $this->post(route('admin.restriction-sets.review', $set), ['action' => 'approve'])->assertForbidden();

        $secretaria = $this->secretaria();
        $this->actingAs($secretaria)->get(route('admin.schedule-restrictions.index'))->assertOk();
        $this->post(route('admin.restriction-sets.review', $set), ['action' => 'return'])->assertSessionHasErrors('comment');
        $this->post(route('admin.restriction-sets.review', $set), ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('aprobada', $set->fresh()->status);
        $this->assertSame($secretaria->id, $set->blocks()->first()->reviewed_by);

        // Aprobada: el martes ya no se le puede programar.
        $schedule()->assertSessionHasErrors();

        // Aprobada queda bloqueada; el docente reporta el error.
        $this->actingAs($this->teacherUser)
            ->put(route('admin.my-restrictions.update', $set->blocks()->first()), [...$block, 'reason' => 'Cambio'])
            ->assertSessionHasErrors('approval');
        $this->post(route('admin.restriction-sets.request-correction', $set))->assertSessionHasErrors('comment');
        $this->post(route('admin.restriction-sets.request-correction', $set), ['comment' => 'Puse lunes y era martes.'])->assertSessionHasNoErrors();
        $this->assertSame('correccion_solicitada', $set->fresh()->status);

        // Mientras Secretaría decide, sigue aplicando.
        $schedule()->assertSessionHasErrors();

        // Secretaría la reabre: vuelve a captura y deja de aplicar hasta aprobarse de nuevo.
        $this->actingAs($secretaria)->post(route('admin.restriction-sets.review', $set), ['action' => 'reopen', 'comment' => 'Corrígelo.'])
            ->assertSessionHasNoErrors();
        $this->assertSame('captura', $set->fresh()->status);
        $this->actingAs($this->teacherUser)
            ->put(route('admin.my-restrictions.update', $set->blocks()->first()), [...$block, 'day_of_week' => 2, 'reason' => 'Era martes'])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ['enviada', 'aprobada', 'correccion_solicitada', 'reabierta'],
            $set->approvalEvents()->reorder('id')->pluck('action')->all(),
        );

        // Otro docente no toca restricciones ajenas.
        $other = User::factory()->create()->assignRole('docente');
        TeacherProfile::create(['people_id' => People::create(['user_id' => $other->id, 'first_name' => 'Otro', 'paternal_surname' => 'Docente'])->id, 'status' => 'active']);
        $this->actingAs($other)->delete(route('admin.my-restrictions.destroy', $set->blocks()->first()))->assertForbidden();
        $this->post(route('admin.restriction-sets.submit', $set))->assertForbidden();
    }

    public function test_restrictions_can_be_copied_from_the_previous_semester(): void
    {
        $next = AcademicPeriod::create([
            'code' => '2027-1', 'name' => 'Ene-Jun 2027',
            'starts_at' => $this->period->ends_at->addWeek(), 'ends_at' => $this->period->ends_at->addMonths(6),
        ]);

        $this->actingAs($this->teacherUser)->post(route('admin.my-restrictions.store'), [
            'academic_period_id' => $this->period->id, 'day_of_week' => 5, 'start_time' => '07:00', 'end_time' => '13:00', 'reason' => 'Guardia en el IMSS',
        ]);
        $current = ScheduleRestrictionSet::firstOrFail();
        $this->post(route('admin.restriction-sets.submit', $current));
        $this->actingAs($this->secretaria())->post(route('admin.restriction-sets.review', $current), ['action' => 'approve']);

        // Por omisión se muestra el semestre próximo.
        $this->actingAs($this->teacherUser)->get(route('admin.my-restrictions.index'))
            ->assertInertia(fn ($page) => $page->where('period.id', $next->id)->where('canCopy', true));

        $this->post(route('admin.my-restrictions.copy', $next))->assertSessionHasNoErrors();

        $copy = ScheduleRestrictionSet::where('academic_period_id', $next->id)->firstOrFail();
        $this->assertSame('captura', $copy->status);
        $this->assertSame(['Guardia en el IMSS'], $copy->blocks()->pluck('reason')->all());
        $this->assertSame('pendiente_revision', $copy->blocks()->first()->status);

        // Un semestre que ya terminó no acepta restricciones.
        $past = AcademicPeriod::create(['code' => '2025-2', 'name' => 'Ago-Dic 2025', 'starts_at' => now()->subYear(), 'ends_at' => now()->subMonths(7)]);
        $this->post(route('admin.my-restrictions.store'), [
            'academic_period_id' => $past->id, 'day_of_week' => 1, 'start_time' => '07:00', 'end_time' => '09:00', 'reason' => 'X',
        ])->assertSessionHasErrors('academic_period_id');
    }

    /* ------------------------------------------------------------------ */
    /* Criterios de evaluación aprobados por Secretaría Académica */
    /* ------------------------------------------------------------------ */

    public function test_criteria_are_approved_by_secretaria_and_locked(): void
    {
        $section = $this->section();
        $this->actingAs($this->teacherUser);

        // Sin 100 % no se envían.
        $this->post(route('admin.courses.criteria.store', $section), ['name' => 'Exámenes', 'modality' => 'teorica', 'weight' => 60]);
        $this->post(route('admin.courses.plan.submit', $section))->assertSessionHasErrors('approval');
        $this->post(route('admin.courses.criteria.store', $section), ['name' => 'Prácticas', 'modality' => 'clinica', 'weight' => 40]);
        [$exams] = $section->criteria()->get()->all();

        // Antes de aprobarse no se capturan evaluaciones y el acta no se envía.
        $this->post(route('admin.courses.evaluations.store', $section), ['evaluation_criterion_id' => $exams->id, 'partial' => 1, 'name' => 'Examen 1'])
            ->assertSessionHasErrors('approval');
        $this->assertContains('Los criterios de evaluación deben estar aprobados por Secretaría Académica.', (new GradeCalculator($section->fresh()))->issues());

        $this->post(route('admin.courses.plan.submit', $section))->assertSessionHasNoErrors();
        $this->assertSame('enviada', $section->plan()->status);

        // Enviados: ni criterios, ni parciales, ni condiciones.
        $this->put(route('admin.evaluation-criteria.update', $exams), ['name' => 'Exámenes', 'modality' => 'teorica', 'weight' => 50])->assertSessionHasErrors('approval');
        $this->put(route('admin.courses.update', $section), ['partials' => 3])->assertSessionHasErrors('approval');
        $this->post(route('admin.courses.conditions.store', $section), ['type' => 'asistencia', 'minimum' => 80])->assertSessionHasErrors('approval');

        // Solo Secretaría Académica aprueba (Control Escolar tampoco).
        $this->post(route('admin.courses.plan.review', $section), ['action' => 'approve'])->assertForbidden();
        $this->actingAs($this->controlEscolar())->post(route('admin.courses.plan.review', $section), ['action' => 'approve'])->assertForbidden();

        $secretaria = $this->secretaria();
        $this->actingAs($secretaria)->get(route('admin.evaluation-plans.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('counts.enviada', 1)->has('sections.data', 1));
        $this->get(route('admin.courses.show', $section))->assertOk();
        $this->post(route('admin.courses.plan.review', $section), ['action' => 'approve'])->assertSessionHasNoErrors();

        // Aprobados: el docente captura evaluaciones, pero ya no cambia los criterios.
        $this->actingAs($this->teacherUser);
        $this->post(route('admin.courses.evaluations.store', $section), ['evaluation_criterion_id' => $exams->id, 'partial' => 1, 'name' => 'Examen 1'])
            ->assertSessionHasNoErrors();
        $this->put(route('admin.evaluation-criteria.update', $exams), ['name' => 'Exámenes', 'modality' => 'teorica', 'weight' => 50])->assertSessionHasErrors('approval');
        $this->delete(route('admin.evaluation-criteria.destroy', $exams))->assertSessionHasErrors('approval');

        // Reporta el error; Secretaría rechaza el reporte y siguen bloqueados.
        $this->post(route('admin.courses.plan.request-correction', $section), ['comment' => 'Prácticas debía valer 50 %.'])->assertSessionHasNoErrors();
        $this->actingAs($secretaria)->post(route('admin.courses.plan.review', $section), ['action' => 'reject_correction', 'comment' => 'Así lo acordó la academia.'])
            ->assertSessionHasNoErrors();
        $this->assertSame('aprobada', $section->plan()->status);

        // Lo reporta otra vez y Secretaría lo reabre: el docente corrige y vuelve a enviar.
        $this->actingAs($this->teacherUser)->post(route('admin.courses.plan.request-correction', $section), ['comment' => 'Insisto: 50 %.']);
        $this->actingAs($secretaria)->post(route('admin.courses.plan.review', $section), ['action' => 'reopen', 'comment' => 'Corrígelo.'])->assertSessionHasNoErrors();

        $this->actingAs($this->teacherUser);
        $this->put(route('admin.evaluation-criteria.update', $exams), ['name' => 'Exámenes', 'modality' => 'teorica', 'weight' => 50])->assertSessionHasNoErrors();
        // Las evaluaciones siguen capturándose mientras se corrige, pero el acta espera la nueva aprobación.
        $this->post(route('admin.courses.evaluations.store', $section), ['evaluation_criterion_id' => $exams->id, 'partial' => 1, 'name' => 'Examen 2'])
            ->assertSessionHasNoErrors();
        $this->assertContains('Los criterios de evaluación deben estar aprobados por Secretaría Académica.', (new GradeCalculator($section->fresh()))->issues());

        $this->assertSame(
            ['enviada', 'aprobada', 'correccion_solicitada', 'correccion_rechazada', 'correccion_solicitada', 'reabierta'],
            $section->plan()->approvalEvents()->reorder('id')->pluck('action')->all(),
        );
    }

    public function test_teacher_sees_own_schedule_and_teaching_load(): void
    {
        $anatomy = $this->section('Anatomía');
        $histology = $this->section('Histología');
        $this->section('Fisiología', mine: false)->schedules()->create(['day_of_week' => 1, 'start_time' => '07:00', 'end_time' => '09:00']);

        $anatomy->schedules()->create(['day_of_week' => 1, 'start_time' => '07:00', 'end_time' => '09:00']);
        $anatomy->schedules()->create(['day_of_week' => 3, 'start_time' => '07:00', 'end_time' => '08:30']);
        $histology->schedules()->create(['day_of_week' => 1, 'start_time' => '10:00', 'end_time' => '12:00']);

        [, $student] = $this->student('Ana');
        foreach ([$anatomy, $histology] as $section) {
            CourseEnrollment::create(['student_profile_id' => $student->id, 'class_section_id' => $section->id, 'status' => 'cursando']);
        }

        $this->actingAs($this->teacherUser)->get(route('admin.my-teaching-load.index'))->assertInertia(fn ($page) => $page
            ->component('admin/my-teaching/Index')
            ->where('summary.weekly_hours', 5.5)
            ->where('summary.sections', 2)
            ->where('summary.groups', 1)
            // El mismo alumno en dos materias cuenta una vez.
            ->where('summary.students', 1)
            ->where('summary.days', 2)
            ->has('sections', 2)
            ->where('sections.0.weekly_hours', 3.5)
            ->where('byDay.0.day_of_week', 1)
            ->where('byDay.0.hours', 4)
            ->where('byDay.0.from', '07:00')
            ->where('byDay.0.to', '12:00'));

        $this->get(route('admin.dashboard'))->assertInertia(fn ($page) => $this->assertSame(
            5.5,
            collect($page->toArray()['props']['stats'])->firstWhere('label', 'Mis horas de clase por semana')['value'],
        ));

        // Un alumno no entra.
        [$user] = $this->student('Beto');
        $this->actingAs($user)->get(route('admin.my-teaching-load.index'))->assertForbidden();
    }

    public function test_teacher_and_secretaria_see_what_is_pending(): void
    {
        $approved = $this->section('Anatomía');
        $pending = $this->section('Histología');
        $this->section('Fisiología', mine: false);

        // Materias de un periodo que ya terminó no cuentan.
        $past = AcademicPeriod::create(['code' => '2025-2', 'name' => 'Ago-Dic 2025', 'starts_at' => now()->subYear(), 'ends_at' => now()->subMonths(7)]);
        $this->section('Bioquímica', AcademicGroup::create(['cohort_id' => $this->cohort->id, 'academic_period_id' => $past->id, 'period_number' => 1, 'code' => '1Z']));

        $this->actingAs($this->teacherUser)->post(route('admin.courses.criteria.template', $approved));
        $this->approvePlan($approved);
        $this->post(route('admin.courses.criteria.template', $pending));
        $this->post(route('admin.courses.plan.submit', $pending))->assertSessionHasNoErrors();

        $stat = fn ($page, string $label) => collect($page->toArray()['props']['stats'])->firstWhere('label', $label);

        // Docente: aviso en Mis materias y en el Panel.
        $this->get(route('admin.my-classes.index'))->assertInertia(fn ($page) => $page
            ->where('pendingCriteria.0.id', $this->period->id)
            ->where('pendingCriteria.0.count', 1)
            ->where('sections.0.evaluation_plan.status', 'aprobada')
            ->where('sections.1.evaluation_plan.status', 'enviada'));
        $this->get(route('admin.dashboard'))->assertInertia(fn ($page) => $this->assertSame(1, $stat($page, 'Materias sin criterios aprobados')['value']));

        // Secretaría Académica: lo que espera su aprobación.
        $this->actingAs($this->secretaria())->get(route('admin.dashboard'))->assertInertia(function ($page) use ($stat) {
            $this->assertSame(1, $stat($page, 'Criterios por aprobar')['value']);
            $this->assertSame(0, $stat($page, 'Restricciones por aprobar')['value']);
            $this->assertSame(0, $stat($page, 'Errores reportados por docentes')['value']);
            $this->assertNull($stat($page, 'Materias sin criterios aprobados'));
        });

        // Sin periodo elegido, la lista muestra el vigente y los próximos.
        $this->get(route('admin.evaluation-plans.index'))->assertInertia(fn ($page) => $page->has('sections.data', 1)->where('sections.data.0.id', $pending->id));
    }

    /* ------------------------------------------------------------------ */
    /* Periodos de captura de calificaciones */
    /* ------------------------------------------------------------------ */

    public function test_control_escolar_opens_and_closes_capture_periods(): void
    {
        $this->finalCapture->delete();
        [$section, $ana, , $evaluations] = $this->gradedSection();
        [$exam1, $exam2] = $evaluations->all();

        // Sin periodo de captura abierto: no se guarda ni se envía el acta.
        $this->put(route('admin.courses.scores.update', $section), ['scores' => $this->scores($section, $ana, [$exam1->id => 9])])
            ->assertSessionHasErrors('capture');
        $this->assertSame(0, EvaluationScore::count());
        $this->get(route('admin.courses.show', $section))->assertInertia(fn ($page) => $page->where('capture.partials', [])->where('capture.final', false));

        // El docente no maneja los periodos de captura.
        $this->post(route('admin.grade-capture.store', $this->period), ['partial' => 1])->assertForbidden();

        // Control Escolar abre el parcial 1: solo se captura ese parcial.
        $control = $this->controlEscolar();
        $this->actingAs($control)->get(route('admin.grade-reports.index'))
            ->assertInertia(fn ($page) => $page->where('capture.canManage', true)->where('capture.partials', [1, 2]));
        $this->post(route('admin.grade-capture.store', $this->period), ['partial' => 1, 'closes_at' => now()->addWeek()->format('Y-m-d H:i')])
            ->assertSessionHasNoErrors();
        $this->post(route('admin.grade-capture.store', $this->period), ['partial' => 1])->assertSessionHasErrors('partial');

        $this->actingAs($this->teacherUser);
        $this->put(route('admin.courses.scores.update', $section), ['scores' => $this->scores($section, $ana, [$exam1->id => 9])])
            ->assertSessionHasNoErrors();
        $this->put(route('admin.courses.scores.update', $section), ['scores' => $this->scores($section, $ana, [$exam2->id => 8])])
            ->assertSessionHasErrors('capture');
        $this->assertSame(1, EvaluationScore::count());
        $this->post(route('admin.courses.submit', $section))->assertSessionHasErrors('report');

        // Al cerrarlo ya no se modifica, tampoco borrando la evaluación.
        $window = GradeCaptureWindow::where('partial', 1)->first();
        $this->actingAs($control)->post(route('admin.grade-capture.close', $window))->assertSessionHasNoErrors();
        $this->assertSame('cerrado', $window->fresh()->status);
        $this->assertSame($control->id, $window->fresh()->closed_by);

        $this->actingAs($this->teacherUser);
        $this->put(route('admin.courses.scores.update', $section), ['scores' => $this->scores($section, $ana, [$exam1->id => 10])])
            ->assertSessionHasErrors('capture');
        $this->delete(route('admin.evaluations.destroy', $exam1))->assertSessionHasErrors('capture');
        $this->assertSame(9.0, (float) EvaluationScore::value('score'));

        // Se puede volver a activar.
        $this->actingAs($control)->post(route('admin.grade-capture.store', $this->period), ['partial' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, GradeCaptureWindow::where('partial', 1)->count());
        $this->assertTrue($window->fresh()->is_open);
    }

    public function test_capture_periods_follow_their_dates(): void
    {
        $this->finalCapture->delete();
        [$section, $ana, , $evaluations] = $this->gradedSection();
        $exam1 = $evaluations->first();
        $control = $this->controlEscolar();

        // Programada: abre después.
        $this->actingAs($control)->post(route('admin.grade-capture.store', $this->period), [
            'partial' => null,
            'opens_at' => now()->addDay()->format('Y-m-d H:i'),
            'closes_at' => now()->addDays(3)->format('Y-m-d H:i'),
        ])->assertSessionHasNoErrors();
        $window = GradeCaptureWindow::first();
        $this->assertSame('programado', $window->state);

        $this->post(route('admin.grade-capture.store', $this->period), ['closes_at' => now()->subDay()->format('Y-m-d H:i')])
            ->assertSessionHasErrors('closes_at');
        $this->put(route('admin.grade-capture.update', $window), [
            'opens_at' => now()->addDays(2)->format('Y-m-d H:i'),
            'closes_at' => now()->addDay()->format('Y-m-d H:i'),
        ])->assertSessionHasErrors('closes_at');

        $this->actingAs($this->teacherUser)
            ->put(route('admin.courses.scores.update', $section), ['scores' => $this->scores($section, $ana, [$exam1->id => 9])])
            ->assertSessionHasErrors('capture');

        // Llega la fecha de inicio: abierta para todos los parciales.
        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $this->assertSame('abierto', $window->fresh()->state);
        $this->put(route('admin.courses.scores.update', $section), ['scores' => $this->scores($section, $ana, [$exam1->id => 9])])
            ->assertSessionHasNoErrors();

        // Pasa la fecha de cierre: se cierra sola.
        $this->travel(3)->days();
        $this->assertSame('cerrado', $window->fresh()->state);
        $this->put(route('admin.courses.scores.update', $section), ['scores' => $this->scores($section, $ana, [$exam1->id => 7])])
            ->assertSessionHasErrors('capture');
    }

    public function test_returned_report_can_be_corrected_with_capture_closed(): void
    {
        [$section, $ana, $beto, $evaluations] = $this->gradedSection();
        [$exam1, $exam2, $practice] = $evaluations->all();

        $this->put(route('admin.courses.scores.update', $section), ['scores' => [
            ...$this->scores($section, $ana, [$exam1->id => 9, $exam2->id => 9, $practice->id => 9]),
            ...$this->scores($section, $beto, [$exam1->id => 7, $exam2->id => 7, $practice->id => 7]),
        ]])->assertSessionHasNoErrors();
        $this->post(route('admin.courses.submit', $section))->assertSessionHasNoErrors();

        // Control Escolar cierra la captura y devuelve el acta: el docente corrige y reenvía.
        $control = $this->controlEscolar();
        $this->actingAs($control)->post(route('admin.grade-capture.close', $this->finalCapture))->assertSessionHasNoErrors();
        $this->post(route('admin.courses.review', $section), ['action' => 'return', 'comment' => 'Revise a Beto'])->assertSessionHasNoErrors();

        $this->actingAs($this->teacherUser);
        $this->get(route('admin.courses.show', $section))->assertInertia(fn ($page) => $page->where('capture.correction', true)->where('capture.final', true));
        $this->put(route('admin.courses.scores.update', $section), ['scores' => $this->scores($section, $beto, [$exam1->id => 8])])
            ->assertSessionHasNoErrors();
        $this->post(route('admin.courses.submit', $section))->assertSessionHasNoErrors();
        $this->assertSame('enviada', $section->gradeReport()->value('status'));
    }
}
