<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\ClassSchedule;
use App\Models\TeacherAvailability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Restricciones de horario del docente: indica en qué días y horas puede dar
 * clase y por qué. Secretaría Académica las aprueba o rechaza; solo las
 * aprobadas se usan al armar los horarios (TeacherAvailability::blocksFor).
 */
class ScheduleRestrictionController extends Controller
{
    /** Docente: sus solicitudes. */
    public function mine(Request $request): Response
    {
        $teacher = $request->user()->people?->teacherProfile;

        return Inertia::render('admin/schedule-restrictions/Mine', [
            'hasProfile' => (bool) $teacher,
            'restrictions' => $teacher
                ? $teacher->availabilities()->with('academicPeriod:id,name', 'reviewer:id,name')->get()
                : [],
            'periods' => AcademicPeriod::orderByDesc('starts_at')->get(['id', 'name']),
            'days' => ClassSchedule::DAYS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $teacher = $request->user()->people?->teacherProfile;
        abort_unless($teacher, 403);

        $data = $request->validate([
            'academic_period_id' => ['nullable', 'exists:academic_periods,id'],
            'day_of_week' => ['required', 'integer', Rule::in(array_keys(ClassSchedule::DAYS))],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Explica el motivo de la restricción.',
        ]);

        $teacher->availabilities()->create([
            ...$data,
            'status' => 'pendiente_revision',
            'requested_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Solicitud enviada a Secretaría Académica.');
    }

    /** El docente retira una solicitud que todavía no se revisa. */
    public function destroy(Request $request, TeacherAvailability $restriction): RedirectResponse
    {
        abort_unless(
            $restriction->teacher_profile_id === $request->user()->people?->teacherProfile?->id
            && $restriction->status === 'pendiente_revision',
            403,
        );

        $restriction->delete();

        return back()->with('success', 'Solicitud retirada.');
    }

    /** Secretaría Académica: solicitudes de todos los docentes. */
    public function index(Request $request): Response
    {
        $status = $request->input('status', 'pendiente_revision');

        return Inertia::render('admin/schedule-restrictions/Index', [
            'restrictions' => TeacherAvailability::query()
                ->whereNotNull('requested_by')
                ->when(in_array($status, TeacherAvailability::STATUSES, true), fn ($q) => $q->where('status', $status))
                ->with([
                    'teacher.people:id,first_name,middle_name,paternal_surname,maternal_surname',
                    'academicPeriod:id,name',
                    'reviewer:id,name',
                ])
                ->latest()
                ->paginate(25)
                ->withQueryString(),
            'counts' => TeacherAvailability::whereNotNull('requested_by')
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
            'statuses' => TeacherAvailability::STATUSES,
            'filters' => ['status' => $status],
            'days' => ClassSchedule::DAYS,
        ]);
    }

    public function review(Request $request, TeacherAvailability $restriction): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['aprobada', 'rechazada'])],
            'review_notes' => ['nullable', 'required_if:status,rechazada', 'string', 'max:1000'],
        ], [
            'review_notes.required_if' => 'Indica el motivo del rechazo.',
        ]);

        $restriction->update([
            ...$data,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return back()->with('success', $data['status'] === 'aprobada'
            ? 'Restricción aprobada: se aplicará al armar los horarios.'
            : 'Restricción rechazada.');
    }
}
