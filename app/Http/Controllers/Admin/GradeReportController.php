<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\AcademicProgram;
use App\Models\ClassSection;
use App\Models\GradeReport;
use App\Models\Setting;
use App\Support\GradeAccess;
use App\Support\GradeCalculator;
use App\Support\GradeCapture;
use App\Support\GradeWorkflow;
use App\Support\PdfRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Actas de calificaciones: envío del docente, autorización de Control Escolar,
 * devoluciones, correcciones y el acta imprimible.
 */
class GradeReportController extends Controller
{
    /** Control Escolar: todas las materias del periodo con el estado de su acta. */
    public function index(Request $request): Response
    {
        $periodId = $request->integer('academic_period_id') ?: AcademicPeriod::current()?->id;
        $status = $request->input('status');

        $base = ClassSection::query()
            ->whereHas('group', fn ($q) => $q
                ->where('academic_period_id', $periodId)
                ->when($request->integer('academic_program_id'), fn ($q, $id) => $q->whereHas('cohort', fn ($q) => $q->where('academic_program_id', $id))));

        // Sin acta todavía = en captura.
        $withStatus = fn ($query, string $value) => $value === 'captura'
            ? $query->where(fn ($q) => $q->whereDoesntHave('gradeReport')->orWhereHas('gradeReport', fn ($q) => $q->where('status', 'captura')))
            : $query->whereHas('gradeReport', fn ($q) => $q->where('status', $value));

        $counts = collect(GradeReport::STATUSES)->mapWithKeys(fn ($value) => [$value => $withStatus(clone $base, $value)->count()]);

        $sections = (clone $base)
            ->when(in_array($status, GradeReport::STATUSES, true), fn ($q) => $withStatus($q, $status))
            ->when($request->input('search'), fn ($q, $search) => $q->where(fn ($q) => $q
                ->whereHas('subject', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                ->orWhereHas('teacher.people', fn ($q) => $q->search($search))
                ->orWhereHas('group', fn ($q) => $q->where('code', 'like', "%{$search}%"))))
            ->with([
                'subject:id,code,name',
                'group:id,code,period_number,cohort_id',
                'group.cohort.academicProgram:id,name,code',
                'teacher.people:id,first_name,paternal_surname,maternal_surname',
                'gradeReport:id,class_section_id,status,folio,submitted_at,authorized_at',
            ])
            ->withCount(['courseEnrollments' => fn ($q) => $q->active()])
            ->orderBy(AcademicGroup::select('code')->whereColumn('academic_groups.id', 'class_sections.academic_group_id'))
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('admin/grade-reports/Index', [
            'sections' => $sections,
            'counts' => $counts,
            'statuses' => GradeReport::STATUSES,
            'filters' => [...$request->only('status', 'search', 'academic_program_id'), 'academic_period_id' => $periodId],
            'periods' => AcademicPeriod::orderByDesc('starts_at')->get(['id', 'name']),
            'programs' => AcademicProgram::orderBy('name')->get(['id', 'name']),
            'capture' => $this->captureWindows($request, $periodId),
        ]);
    }

    /** Periodos de captura del periodo elegido, para que Control Escolar los active y cierre. */
    private function captureWindows(Request $request, ?int $periodId): ?array
    {
        $period = $periodId ? AcademicPeriod::find($periodId) : null;

        if (! $period) {
            return null;
        }

        return [
            'period' => $period->only('id', 'name'),
            'windows' => $period->gradeCaptureWindows()->with('opener:id,name', 'closer:id,name')->get(),
            'partials' => GradeCaptureWindowController::partialOptions($period),
            'canManage' => $request->user()->can('grade-capture.manage'),
        ];
    }

    public function submit(Request $request, ClassSection $classSection): RedirectResponse
    {
        GradeAccess::ensureCanCapture($request->user(), $classSection);
        GradeCapture::ensureFinalOpen($classSection);
        GradeWorkflow::submit($classSection, $request->user(), $this->comment($request));

        return back()->with('success', 'Acta enviada a Control Escolar para su autorización.');
    }

    public function requestCorrection(Request $request, ClassSection $classSection): RedirectResponse
    {
        GradeAccess::ensureCanCapture($request->user(), $classSection);
        GradeWorkflow::requestCorrection($classSection, $request->user(), $this->comment($request, true));

        return back()->with('success', 'Solicitud de corrección enviada a Control Escolar.');
    }

    /** Control Escolar: autorizar, devolver, reabrir o rechazar la corrección. */
    public function review(Request $request, ClassSection $classSection): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['authorize', 'return', 'reopen', 'reject_correction'])],
        ]);

        $user = $request->user();

        match ($data['action']) {
            'authorize' => GradeWorkflow::authorize($classSection, $user, $this->comment($request)),
            'return' => GradeWorkflow::returnToTeacher($classSection, $user, $this->comment($request, true)),
            'reopen' => GradeWorkflow::reopen($classSection, $user, $this->comment($request, true)),
            'reject_correction' => GradeWorkflow::rejectCorrection($classSection, $user, $this->comment($request, true)),
        };

        return back()->with('success', match ($data['action']) {
            'authorize' => 'Acta autorizada. Las calificaciones quedaron registradas y bloqueadas.',
            'return' => 'Acta devuelta al docente.',
            'reopen' => 'Acta reabierta para corrección.',
            'reject_correction' => 'Solicitud de corrección rechazada.',
        });
    }

    /** Acta imprimible. Mientras no esté autorizada sale como borrador. */
    public function pdf(Request $request, ClassSection $classSection): HttpResponse
    {
        GradeAccess::ensureCanView($request->user(), $classSection);

        $classSection->load([
            'subject', 'teacher.people',
            'group.cohort.academicProgram', 'group.academicPeriod',
            'criteria', 'conditions.criterion', 'attendanceSessions:id,class_section_id',
        ]);

        $report = $classSection->report()->load('authorizer:id,name', 'submitter:id,name');
        $calculator = new GradeCalculator($classSection);

        $html = view('grades.acta', [
            'section' => $classSection,
            'report' => $report,
            'rows' => $calculator->rows(),
            'passing' => GradeCalculator::passingGrade(),
            'institution' => Setting::get('institution.name', 'Facultad de Odontología'),
            'university' => Setting::get('institution.university', ''),
            'generatedAt' => now(),
            'generatedBy' => $request->user()->name,
        ])->render();

        $name = 'acta-'.($report->folio ?? 'borrador').'-'.str($classSection->subject->name)->slug().'.pdf';

        return PdfRenderer::render($html, $name, landscape: true);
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
