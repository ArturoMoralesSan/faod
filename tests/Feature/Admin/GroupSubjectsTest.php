<?php

namespace Tests\Feature\Admin;

use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\AcademicProgram;
use App\Models\Cohort;
use App\Models\KnowledgeArea;
use App\Models\People;
use App\Models\StudyPlan;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Materias del grupo cargadas desde el plan de estudios y docentes que pueden
 * darlas por área de conocimiento.
 */
class GroupSubjectsTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private Cohort $cohort;

    private StudyPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('control_escolar'));

        $this->period = AcademicPeriod::create([
            'code' => '2026-2', 'name' => '2026-2',
            'starts_at' => '2026-08-03', 'ends_at' => '2026-11-20', 'is_current' => true,
        ]);
        $program = AcademicProgram::create(['type' => 'licenciatura', 'code' => 'LCD', 'name' => 'Cirujano Dentista']);
        $this->cohort = Cohort::create(['academic_program_id' => $program->id, 'name' => 'Gen 2026', 'starts_at' => now()->subYear(), 'status' => 'en_curso']);

        $this->plan = StudyPlan::create(['academic_program_id' => $program->id, 'name' => 'Plan LCD', 'version' => '2023']);
        $this->planSubject('Anatomía', 1);
        $this->planSubject('Histología', 1);
        $this->planSubject('Optativa: Arte dental', 1, required: false);
        $this->planSubject('Fisiología', 2);
    }

    private function planSubject(string $name, int $semester, bool $required = true): Subject
    {
        $subject = Subject::create([
            'code' => 'S-'.Subject::count(), 'name' => $name,
            'theory_hours' => 64, 'practice_hours' => 32, 'is_active' => true,
        ]);
        $this->plan->subjects()->attach($subject->id, ['period_number' => $semester, 'is_required' => $required]);

        return $subject;
    }

    private function createGroup(array $overrides = []): TestResponse
    {
        return $this->post(route('admin.groups.store'), [
            'cohort_id' => $this->cohort->id,
            'academic_period_id' => $this->period->id,
            'period_number' => 1,
            'code' => '1A',
            'study_plan_id' => $this->plan->id,
            ...$overrides,
        ]);
    }

    private function subjectsOf(AcademicGroup $group): array
    {
        return $group->classSections()->with('subject')->get()->pluck('subject.name')->sort()->values()->all();
    }

    public function test_new_group_loads_the_required_subjects_of_its_semester(): void
    {
        $response = $this->createGroup();

        $group = AcademicGroup::firstWhere('code', '1A');
        $response->assertRedirect(route('admin.groups.planner', $group));

        $this->assertSame($this->plan->id, $group->study_plan_id);
        $this->assertSame(['Anatomía', 'Histología'], $this->subjectsOf($group));
        $this->assertTrue($group->classSections()->whereNotNull('teacher_profile_id')->doesntExist());
    }

    public function test_optional_subjects_load_when_asked(): void
    {
        $this->createGroup(['include_optional' => true]);

        $this->assertSame(
            ['Anatomía', 'Histología', 'Optativa: Arte dental'],
            $this->subjectsOf(AcademicGroup::firstWhere('code', '1A')),
        );
    }

    public function test_group_without_plan_starts_without_subjects(): void
    {
        $this->createGroup(['study_plan_id' => null]);

        $group = AcademicGroup::firstWhere('code', '1A');
        $this->assertSame([], $this->subjectsOf($group));
    }

    public function test_plan_must_belong_to_the_program_of_the_cohort(): void
    {
        $other = AcademicProgram::create(['type' => 'maestria', 'code' => 'MCE', 'name' => 'Maestría']);
        $otherPlan = StudyPlan::create(['academic_program_id' => $other->id, 'name' => 'Plan MCE', 'version' => '2023']);

        $this->createGroup(['study_plan_id' => $otherPlan->id])->assertSessionHasErrors('study_plan_id');
    }

    public function test_load_plan_subjects_adds_only_the_missing_ones(): void
    {
        $this->createGroup();
        $group = AcademicGroup::firstWhere('code', '1A');
        $group->classSections()->whereHas('subject', fn ($q) => $q->where('name', 'Histología'))->delete();

        $this->post(route('admin.groups.load-plan-subjects', $group))->assertSessionHas('success', 'Se agregaron 1 materias del plan.');
        $this->assertSame(['Anatomía', 'Histología'], $this->subjectsOf($group));

        $this->post(route('admin.groups.load-plan-subjects', $group), ['include_optional' => true]);
        $this->assertSame(['Anatomía', 'Histología', 'Optativa: Arte dental'], $this->subjectsOf($group));
    }

    public function test_subject_knowledge_areas_are_saved(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('SuperAdmin'));
        $area = KnowledgeArea::create(['name' => 'Ciencias básicas']);
        $subject = Subject::firstWhere('name', 'Anatomía');

        $this->put(route('admin.subjects.update', $subject), [
            'code' => $subject->code, 'name' => $subject->name, 'is_active' => true,
            'knowledge_area_ids' => [$area->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame([$area->id], $subject->knowledgeAreas()->pluck('knowledge_areas.id')->all());
    }

    public function test_planner_shows_who_can_teach_each_subject(): void
    {
        $area = KnowledgeArea::create(['name' => 'Ciencias básicas']);
        Subject::firstWhere('name', 'Anatomía')->knowledgeAreas()->attach($area);

        $people = People::create(['first_name' => 'Laura', 'paternal_surname' => 'Docente']);
        $teacher = TeacherProfile::create(['people_id' => $people->id, 'status' => 'active']);
        $teacher->knowledgeAreas()->attach($area);

        $this->createGroup();
        $group = AcademicGroup::firstWhere('code', '1A');

        $this->get(route('admin.groups.planner', $group))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('group.study_plan.id', $this->plan->id)
                ->where('group.class_sections.0.subject.knowledge_areas.0.id', $area->id)
                ->where('teachers.0.knowledge_area_ids', [$area->id])
                // 3 de agosto al 20 de noviembre: 16 semanas.
                ->where('weeks', 16));
    }
}
