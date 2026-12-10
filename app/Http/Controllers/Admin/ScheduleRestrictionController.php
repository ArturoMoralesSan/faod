<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\ClassSchedule;
use App\Models\ScheduleRestrictionSet;
use App\Models\TeacherAvailability;
use App\Models\TeacherProfile;
use App\Support\ApprovalWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Restricciones de horario del docente, por semestre.
 *
 * Al inicio de cada semestre el docente carga los días y horas en que puede
 * dar clase, con su motivo, y los envía a Secretaría Académica. Aprobados
 * quedan bloqueados y son los únicos que limitan los horarios
 * (TeacherAvailability::blocksFor). Para cambiarlos el docente reporta el
 * error y Secretaría los reabre (App\Support\ApprovalWorkflow).
 */
class ScheduleRestrictionController extends Controller
{
    /* ------------------------------ Docente ------------------------------ */

    public function mine(Request $request): Response
    {
        $teacher = $this->teacher($request, required: false);
        $periods = $this->openPeriods();
        $period = $periods->firstWhere('id', $request->integer('academic_period_id'))
            ?? $periods->first(fn (AcademicPeriod $p) => $p->starts_at?->gt(today()))
            ?? $periods->last();

        $set = $teacher && $period
            ? $teacher->restrictionSets()
                ->where('academic_period_id', $period->id)
                ->with('blocks', 'submitter:id,name', 'reviewer:id,name', 'approvalEvents.user:id,name')
                ->first()
            : null;

        return Inertia::render('admin/schedule-restrictions/Mine', [
            'hasProfile' => (bool) $teacher,
            'periods' => $periods->map->only('id', 'name', 'starts_at', 'ends_at')->values(),
            'period' => $period?->only('id', 'name', 'starts_at', 'ends_at'),
            'set' => $set,
            'canCopy' => $teacher && $period && $this->previousSet($teacher, $period) !== null,
            'history' => $teacher
                ? $teacher->restrictionSets()->with('academicPeriod:id,name,starts_at')->withCount('blocks')->get()
                    ->sortByDesc(fn ($s) => $s->academicPeriod?->starts_at)->values()
                : [],
            // Las que registró administración en el expediente (ya aprobadas).
            'registered' => $teacher
                ? $teacher->availabilities()->whereNull('schedule_restriction_set_id')->whereNull('requested_by')->with('academicPeriod:id,name')->get()
                : [],
            'days' => ClassSchedule::DAYS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $teacher = $this->teacher($request);

        $periodId = $request->validate([
            'academic_period_id' => ['required', Rule::in($this->openPeriods()->pluck('id'))],
        ], [
            'academic_period_id.in' => 'Elige un semestre que no haya terminado.',
        ])['academic_period_id'];

        $set = $teacher->restrictionSets()->firstOrCreate(['academic_period_id' => $periodId], ['status' => 'captura']);
        $this->ensureEditable($set);

        $set->blocks()->create([
            ...$this->validatedBlock($request, $set),
            'teacher_profile_id' => $teacher->id,
            'academic_period_id' => $periodId,
            'status' => 'pendiente_revision',
            'requested_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Horario agregado. Cuando termines, envíalo a Secretaría Académica.');
    }

    public function update(Request $request, TeacherAvailability $restriction): RedirectResponse
    {
        $set = $this->ownSet($request, $restriction);
        $this->ensureEditable($set);

        $restriction->update($this->validatedBlock($request, $set, $restriction));

        return back()->with('success', 'Horario actualizado.');
    }

    public function destroy(Request $request, TeacherAvailability $restriction): RedirectResponse
    {
        $set = $this->ownSet($request, $restriction);
        $this->ensureEditable($set);

        $restriction->delete();

        return back()->with('success', 'Horario eliminado.');
    }

    /** Copia los horarios del semestre anterior para no capturarlos de nuevo. */
    public function copy(Request $request, AcademicPeriod $period): RedirectResponse
    {
        $teacher = $this->teacher($request);
        abort_unless($this->openPeriods()->contains('id', $period->id), 403);

        $set = $teacher->restrictionSets()->firstOrCreate(['academic_period_id' => $period->id], ['status' => 'captura']);
        $this->ensureEditable($set);

        if ($set->blocks()->exists()) {
            return back()->with('error', 'Este semestre ya tiene horarios.');
        }

        $source = $this->previousSet($teacher, $period);
        abort_unless($source, 404);

        foreach ($source->blocks as $block) {
            $set->blocks()->create([
                'teacher_profile_id' => $teacher->id,
                'academic_period_id' => $period->id,
                'day_of_week' => $block->day_of_week,
                'start_time' => $block->start_time,
                'end_time' => $block->end_time,
                'reason' => $block->reason,
                'status' => 'pendiente_revision',
                'requested_by' => $request->user()->id,
            ]);
        }

        return back()->with('success', 'Se copiaron los horarios de '.$source->academicPeriod?->name.'. Revísalos y envíalos.');
    }

    public function submit(Request $request, ScheduleRestrictionSet $restrictionSet): RedirectResponse
    {
        $this->ensureOwner($request, $restrictionSet);
        ApprovalWorkflow::submit($restrictionSet, $request->user(), $this->comment($request));

        return back()->with('success', 'Restricciones enviadas a Secretaría Académica.');
    }

    /** El docente reporta que se equivocó en sus restricciones aprobadas. */
    public function requestCorrection(Request $request, ScheduleRestrictionSet $restrictionSet): RedirectResponse
    {
        $this->ensureOwner($request, $restrictionSet);
        ApprovalWorkflow::requestCorrection($restrictionSet, $request->user(), $this->comment($request, true));

        return back()->with('success', 'Reporte enviado a Secretaría Académica.');
    }

    /* ------------------------ Secretaría Académica ------------------------ */

    public function index(Request $request): Response
    {
        $status = $request->input('status', 'enviada');
        $periodId = $request->integer('academic_period_id') ?: null;

        $base = ScheduleRestrictionSet::query()
            ->when($periodId, fn ($q) => $q->where('academic_period_id', $periodId));

        return Inertia::render('admin/schedule-restrictions/Index', [
            'sets' => (clone $base)
                ->when(in_array($status, ApprovalWorkflow::STATUSES, true), fn ($q) => $q->where('status', $status))
                ->with([
                    'teacher.people:id,first_name,middle_name,paternal_surname,maternal_surname',
                    'academicPeriod:id,name',
                    'blocks',
                    'submitter:id,name',
                    'reviewer:id,name',
                    'approvalEvents.user:id,name',
                ])
                ->latest('submitted_at')
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'counts' => (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'statuses' => ApprovalWorkflow::STATUSES,
            'filters' => ['status' => $status, 'academic_period_id' => $periodId],
            'periods' => AcademicPeriod::orderByDesc('starts_at')->get(['id', 'name']),
            'days' => ClassSchedule::DAYS,
        ]);
    }

    public function review(Request $request, ScheduleRestrictionSet $restrictionSet): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(ApprovalWorkflow::REVIEW_ACTIONS)]])['action'];

        $message = ApprovalWorkflow::review(
            $restrictionSet,
            $request->user(),
            $action,
            $this->comment($request, ApprovalWorkflow::commentRequired($action)),
        );

        return back()->with('success', $message);
    }

    /* ----------------------------- Utilidades ----------------------------- */

    private function teacher(Request $request, bool $required = true): ?TeacherProfile
    {
        $teacher = $request->user()->people?->teacherProfile;
        abort_if($required && ! $teacher, 403);

        return $teacher;
    }

    /** Semestres que no han terminado: en ellos se cargan restricciones. */
    private function openPeriods()
    {
        return AcademicPeriod::notEnded()->orderBy('starts_at')->get();
    }

    private function previousSet(TeacherProfile $teacher, AcademicPeriod $period): ?ScheduleRestrictionSet
    {
        return $teacher->restrictionSets()
            ->where('academic_period_id', '!=', $period->id)
            ->whereHas('blocks')
            ->with('blocks', 'academicPeriod:id,name')
            ->get()
            ->sortByDesc(fn ($set) => $set->academicPeriod?->starts_at ?? $set->created_at)
            ->first(fn ($set) => $set->isInForce());
    }

    private function ownSet(Request $request, TeacherAvailability $restriction): ScheduleRestrictionSet
    {
        $set = $restriction->restrictionSet;
        abort_unless($set && $restriction->teacher_profile_id === $this->teacher($request)->id, 403);

        return $set;
    }

    private function ensureOwner(Request $request, ScheduleRestrictionSet $set): void
    {
        abort_unless($set->teacher_profile_id === $this->teacher($request)->id, 403);
    }

    private function ensureEditable(ScheduleRestrictionSet $set): void
    {
        if (! $set->isEditable()) {
            throw ValidationException::withMessages([
                'approval' => 'Las restricciones de este semestre ya se enviaron o aprobaron. Si hay un error, repórtalo a Secretaría Académica.',
            ]);
        }
    }

    private function validatedBlock(Request $request, ScheduleRestrictionSet $set, ?TeacherAvailability $current = null): array
    {
        $data = $request->validate([
            'day_of_week' => ['required', 'integer', Rule::in(array_keys(ClassSchedule::DAYS))],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Explica el motivo de la restricción.',
        ]);

        $overlaps = $set->blocks()
            ->when($current, fn ($q) => $q->whereKeyNot($current->id))
            ->where('day_of_week', $data['day_of_week'])
            ->where('start_time', '<', $data['end_time'].':00')
            ->where('end_time', '>', $data['start_time'].':00')
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages(['start_time' => 'Se encima con otro horario del mismo día.']);
        }

        return $data;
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
