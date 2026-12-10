<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\ClassSection;
use App\Support\ApprovalWorkflow;
use App\Support\GradeAccess;
use App\Support\GradeWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Criterios de evaluación de cada materia: el docente los envía a Secretaría
 * Académica, que los aprueba o devuelve. Aprobados quedan bloqueados; si el
 * docente se equivocó lo reporta y Secretaría decide si los reabre.
 */
class EvaluationPlanController extends Controller
{
    /** Secretaría Académica: materias del periodo con el estado de sus criterios. */
    public function index(Request $request): Response
    {
        // Sin periodo elegido: el vigente y los próximos (al inicio del semestre
        // los criterios por aprobar son los del periodo que empieza).
        $periodId = $request->integer('academic_period_id') ?: null;
        $status = $request->input('status', 'enviada');

        $base = ClassSection::query()
            ->whereHas('group', fn ($q) => $periodId
                ? $q->where('academic_period_id', $periodId)
                : $q->whereHas('academicPeriod', fn ($q) => $q->notEnded()))
            ->whereNotNull('teacher_profile_id');

        // Sin configuración todavía = en captura.
        $withStatus = fn ($query, string $value) => $value === 'captura'
            ? $query->where(fn ($q) => $q->whereDoesntHave('evaluationPlan')->orWhereHas('evaluationPlan', fn ($q) => $q->where('status', 'captura')))
            : $query->whereHas('evaluationPlan', fn ($q) => $q->where('status', $value));

        $counts = collect(ApprovalWorkflow::STATUSES)->mapWithKeys(fn ($value) => [$value => $withStatus(clone $base, $value)->count()]);

        $sections = (clone $base)
            ->when(in_array($status, ApprovalWorkflow::STATUSES, true), fn ($q) => $withStatus($q, $status))
            ->when($request->input('search'), fn ($q, $search) => $q->where(fn ($q) => $q
                ->whereHas('subject', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                ->orWhereHas('teacher.people', fn ($q) => $q->search($search))
                ->orWhereHas('group', fn ($q) => $q->where('code', 'like', "%{$search}%"))))
            ->with([
                'subject:id,code,name',
                'group:id,code,period_number,cohort_id,academic_period_id',
                'group.academicPeriod:id,name',
                'group.cohort.academicProgram:id,name,code',
                'teacher.people:id,first_name,middle_name,paternal_surname,maternal_surname',
                'criteria',
                'conditions.criterion:id,name',
                'evaluationPlan.submitter:id,name',
                'evaluationPlan.reviewer:id,name',
                'evaluationPlan.approvalEvents.user:id,name',
            ])
            ->orderBy(AcademicGroup::select('code')->whereColumn('academic_groups.id', 'class_sections.academic_group_id'))
            ->paginate(20)
            ->withQueryString();

        $sections->getCollection()->each(function (ClassSection $section) {
            $section->setAttribute('condition_summaries', $section->conditions->map->summary()->all());
            $section->unsetRelation('conditions');
        });

        return Inertia::render('admin/evaluation-plans/Index', [
            'sections' => $sections,
            'counts' => $counts,
            'statuses' => ApprovalWorkflow::STATUSES,
            'filters' => [...$request->only('search'), 'status' => $status, 'academic_period_id' => $periodId],
            'periods' => AcademicPeriod::orderByDesc('starts_at')->get(['id', 'name']),
        ]);
    }

    public function submit(Request $request, ClassSection $classSection): RedirectResponse
    {
        GradeAccess::ensureCanCapture($request->user(), $classSection);
        GradeWorkflow::ensureEditable($classSection);

        ApprovalWorkflow::submit($classSection->plan(), $request->user(), $this->comment($request));

        return back()->with('success', 'Criterios enviados a Secretaría Académica para su aprobación.');
    }

    /** El docente reporta que se equivocó en los criterios aprobados. */
    public function requestCorrection(Request $request, ClassSection $classSection): RedirectResponse
    {
        GradeAccess::ensureCanCapture($request->user(), $classSection);
        GradeWorkflow::ensureEditable($classSection);

        ApprovalWorkflow::requestCorrection($classSection->plan(), $request->user(), $this->comment($request, true));

        return back()->with('success', 'Reporte enviado a Secretaría Académica.');
    }

    public function review(Request $request, ClassSection $classSection): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(ApprovalWorkflow::REVIEW_ACTIONS)]])['action'];

        // Con el acta enviada o autorizada no se cambian los criterios.
        if ($action === 'reopen') {
            GradeWorkflow::ensureEditable($classSection);
        }

        $message = ApprovalWorkflow::review(
            $classSection->plan(),
            $request->user(),
            $action,
            $this->comment($request, ApprovalWorkflow::commentRequired($action)),
        );

        return back()->with('success', $message);
    }

    private function comment(Request $request, bool $required = false): ?string
    {
        return $request->validate([
            'comment' => [$required ? 'required' : 'nullable', 'string', 'max:2000'],
        ], [
            'comment.required' => 'Escribe el motivo.',
        ])['comment'] ?? null;
    }
}
