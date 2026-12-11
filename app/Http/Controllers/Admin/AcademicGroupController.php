<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AcademicGroupRequest;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\ClassSchedule;
use App\Models\Cohort;
use App\Models\StudentProfile;
use App\Models\StudyPlan;
use App\Models\Subject;
use App\Support\AcademicLoad;
use App\Support\GroupSubjects;
use App\Support\TeacherScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Grupos y sus horarios.
 */
class AcademicGroupController extends Controller
{
    public function index(Request $request): Response
    {
        $periodId = $request->integer('academic_period_id') ?: AcademicPeriod::current()?->id;

        $groups = AcademicGroup::query()
            ->tap(fn ($q) => TeacherScope::apply($q, TeacherScope::teacherId($request->user())))
            ->with(['cohort.academicProgram:id,name,code', 'academicPeriod:id,name'])
            ->withCount(['students', 'classSections'])
            ->when($periodId, fn ($q) => $q->where('academic_period_id', $periodId))
            ->when($request->cohort_id, fn ($q, $id) => $q->where('cohort_id', $id))
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('admin/groups/Index', [
            'groups' => $groups,
            'filters' => [...$request->only('cohort_id'), 'academic_period_id' => $periodId],
            ...$this->formData(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/groups/Create', $this->formData());
    }

    public function store(AcademicGroupRequest $request): RedirectResponse
    {
        [$group, $loaded] = DB::transaction(function () use ($request) {
            $data = $request->validated();

            $group = AcademicGroup::create(Arr::except($data, ['student_ids', 'include_optional']));
            $group->students()->sync($data['student_ids'] ?? []);

            // Las materias del semestre salen del plan elegido (sin docente todavía).
            $loaded = GroupSubjects::load($group, (bool) ($data['include_optional'] ?? false));
            AcademicLoad::syncGroup($group->fresh());

            return [$group, $loaded];
        });

        // Con materias cargadas sigue acomodarlas en el tablero.
        $next = $loaded && $request->user()->can('schedules.edit') ? 'admin.groups.planner' : 'admin.groups.show';

        return redirect()
            ->route($next, $group)
            ->with('success', $loaded
                ? "Grupo registrado con {$loaded} materias del plan. Acomódalas y asigna sus docentes."
                : 'Grupo registrado correctamente.');
    }

    /**
     * Grupo con alumnos, materias y horario semanal.
     */
    public function show(AcademicGroup $group): Response
    {
        TeacherScope::ensureVisible($group, request()->user());

        $group->load([
            'cohort.academicProgram:id,name,code',
            'academicPeriod:id,name',
            'studyPlan:id,name,version',
            'students.people:id,first_name,paternal_surname,maternal_surname',
            'classSections.subject:id,code,name',
            'classSections.teacher.people:id,first_name,paternal_surname,maternal_surname',
            'classSections.schedules.space:id,code,name',
        ]);

        // Materias del plan del grupo para su semestre; sin plan, todas las activas.
        $planSubjects = $group->studyPlan
            ? GroupSubjects::fromPlan($group->studyPlan, $group->period_number)
            : Subject::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);

        return Inertia::render('admin/groups/Show', [
            'group' => $group,
            'days' => ClassSchedule::DAYS,
            'planSubjects' => $planSubjects,
        ]);
    }

    public function edit(AcademicGroup $group): Response
    {
        return Inertia::render('admin/groups/Edit', [
            'group' => $group->load('students:id'),
            ...$this->formData($group),
        ]);
    }

    public function update(AcademicGroupRequest $request, AcademicGroup $group): RedirectResponse
    {
        DB::transaction(function () use ($request, $group) {
            $data = $request->validated();

            $group->update(Arr::except($data, ['student_ids', 'include_optional']));

            if (array_key_exists('student_ids', $data)) {
                $group->students()->sync($data['student_ids'] ?? []);
            }

            // Carga académica de los alumnos que entran o salen del grupo.
            AcademicLoad::syncGroup($group->fresh());
        });

        return redirect()
            ->route('admin.groups.show', $group)
            ->with('success', 'Grupo actualizado correctamente.');
    }

    public function destroy(AcademicGroup $group): RedirectResponse
    {
        $group->delete();

        return redirect()
            ->route('admin.groups.index')
            ->with('success', 'Grupo eliminado correctamente.');
    }

    /** Agrega al grupo las materias de su plan que todavía no tiene. */
    public function loadPlanSubjects(Request $request, AcademicGroup $group): RedirectResponse
    {
        if (! $group->studyPlan) {
            return back()->with('error', 'El grupo no tiene plan de estudios: elígelo editando el grupo.');
        }

        $loaded = GroupSubjects::load($group, $request->boolean('include_optional'));

        return back()->with('success', $loaded
            ? "Se agregaron {$loaded} materias del plan."
            : 'El grupo ya tiene todas las materias del plan para su semestre.');
    }

    private function formData(?AcademicGroup $group = null): array
    {
        return [
            'periods' => AcademicPeriod::orderByDesc('starts_at')->get(['id', 'name', 'is_current']),
            // Planes por programa; se propone el de los alumnos de la generación.
            'studyPlans' => StudyPlan::orderByDesc('is_active')
                ->orderByDesc('valid_from')
                ->get(['id', 'academic_program_id', 'name', 'version', 'is_active']),
            // Asignaturas de cada plan por semestre, para mostrar cuáles se cargarán.
            'planSubjects' => DB::table('study_plan_subject')
                ->join('subjects', 'subjects.id', '=', 'study_plan_subject.subject_id')
                ->whereNull('subjects.deleted_at')
                ->where('subjects.is_active', true)
                ->orderBy('study_plan_subject.period_number')
                ->orderBy('study_plan_subject.sort')
                ->get([
                    'study_plan_subject.study_plan_id',
                    'study_plan_subject.period_number',
                    'study_plan_subject.is_required',
                    'subjects.id',
                    'subjects.code',
                    'subjects.name',
                ]),
            'cohorts' => Cohort::with('academicProgram:id,code')
                ->where('status', '!=', 'concluida')
                ->orderByDesc('starts_at')
                ->get(['id', 'name', 'academic_program_id'])
                ->each(fn (Cohort $cohort) => $cohort->setAttribute('suggested_plan_id', GroupSubjects::suggestedPlanId($cohort->id))),
            // Alumnos con inscripción activa (en edición, solo de la generación del grupo).
            'students' => StudentProfile::query()
                ->whereHas('enrollments', fn ($q) => $q
                    ->where('status', 'activo')
                    ->when($group, fn ($q) => $q->where('cohort_id', $group->cohort_id)))
                ->with('people:id,first_name,paternal_surname,maternal_surname')
                ->get(['id', 'people_id', 'registration_number']),
        ];
    }
}
