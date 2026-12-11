<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\EnrollmentRequest;
use App\Models\EnrollmentSlot;
use App\Support\EnrollmentCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Control Escolar: calendario de inscripciones (turnos por promedio) y
 * revisión de las solicitudes y documentos de los alumnos.
 */
class EnrollmentAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $period = $request->integer('academic_period_id')
            ? AcademicPeriod::findOrFail($request->integer('academic_period_id'))
            : (AcademicPeriod::openForEnrollment() ?? AcademicPeriod::current());

        $requests = $period
            ? $period->enrollmentRequests()
                ->with([
                    'student:id,people_id,registration_number',
                    'student.people:id,first_name,middle_name,paternal_surname,maternal_surname',
                    'group:id,code',
                    'reviewer:id,name',
                ])
                ->when($request->input('status'), fn ($q, $status) => $q->where('status', $status))
                ->latest('submitted_at')
                ->get()
                ->map(fn (EnrollmentRequest $item) => [
                    ...$item->only(
                        'id', 'status', 'owes_subjects', 'owed_subjects_detail', 'advanced_intersemestral', 'advanced_detail',
                        'regularized_intersemestral', 'regularized_detail', 'requires_commitment', 'submitted_at',
                        'documents_submitted_at', 'reviewed_at', 'review_notes',
                        'payment_reference', 'payment_date', 'payment_amount',
                    ),
                    'student' => $item->student,
                    'group' => $item->group,
                    'reviewer' => $item->reviewer,
                    'documents' => collect(EnrollmentRequest::DOCUMENTS)->map(fn ($column) => (bool) $item->{$column}),
                ])
            : collect();

        $slots = $period
            ? $period->enrollmentSlots()
                ->with('student:id,people_id,registration_number', 'student.people:id,first_name,middle_name,paternal_surname,maternal_surname')
                ->get()
            : collect();

        $enrolled = $period ? $period->enrollmentRequests()->pluck('student_profile_id')->all() : [];

        return Inertia::render('admin/enrollments/Index', [
            'period' => $period?->only('id', 'name', 'enrollment_starts_at', 'enrollment_ends_at', 'enrollment_slot_minutes'),
            'periods' => AcademicPeriod::orderByDesc('starts_at')->get(['id', 'name']),
            'requests' => $requests,
            'slots' => $slots->map(fn (EnrollmentSlot $slot) => [
                'id' => $slot->id,
                'starts_at' => $slot->starts_at,
                'average' => $slot->average,
                'position' => $slot->position,
                'student' => $slot->student,
                'enrolled' => in_array($slot->student_profile_id, $enrolled, true),
            ]),
            'eligible' => $period ? EnrollmentCalendar::eligibleStudents($period)->count() : 0,
            'statuses' => EnrollmentRequest::STATUSES,
            'filters' => $request->only('status'),
        ]);
    }

    /** Genera los turnos: el mejor promedio primero. */
    public function generate(Request $request, AcademicPeriod $period): RedirectResponse
    {
        $data = $request->validate([
            'starts_on' => ['required', 'date'],
            'day_start' => ['required', 'date_format:H:i'],
            'day_end' => ['required', 'date_format:H:i', 'after:day_start'],
            'per_slot' => ['required', 'integer', 'min:1', 'max:200'],
            'slot_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'skip_weekends' => ['boolean'],
            'recalculate' => ['boolean'],
        ]);

        $period->update(['enrollment_slot_minutes' => $data['slot_minutes']]);
        $count = EnrollmentCalendar::generate($period, $data);

        return back()->with('success', "Se asignaron turnos a {$count} alumnos, ordenados por promedio.");
    }

    /** Cambia la hora o el promedio de un alumno. */
    public function updateSlot(Request $request, EnrollmentSlot $slot): RedirectResponse
    {
        $slot->update($request->validate([
            'starts_at' => ['required', 'date'],
            'average' => ['nullable', 'numeric', 'min:0', 'max:10'],
        ]));

        return back()->with('success', 'Turno actualizado.');
    }

    /** Valida la inscripción o la regresa al alumno con observaciones. */
    public function review(Request $request, EnrollmentRequest $enrollmentRequest): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['validate', 'observe'])],
            'review_notes' => ['nullable', 'required_if:action,observe', 'string', 'max:2000'],
            // Ticket o ficha pagada: obligatorio para aprobar.
            'payment_reference' => [
                'nullable', 'required_if:action,validate', 'string', 'max:60',
                Rule::unique('enrollment_requests', 'payment_reference')
                    ->where('academic_period_id', $enrollmentRequest->academic_period_id)
                    ->ignore($enrollmentRequest->id),
            ],
            'payment_date' => ['nullable', 'required_if:action,validate', 'date', 'before_or_equal:today'],
            'payment_amount' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ], [
            'review_notes.required_if' => 'Escribe qué debe corregir el alumno.',
            'payment_reference.required_if' => 'Captura el folio del ticket o ficha pagada.',
            'payment_reference.unique' => 'Ese folio ya está registrado en otra inscripción de este periodo.',
            'payment_date.required_if' => 'Captura la fecha de pago.',
            'payment_date.before_or_equal' => 'La fecha de pago no puede ser futura.',
        ]);

        $validate = $data['action'] === 'validate';

        $enrollmentRequest->update([
            'status' => $validate ? 'validada' : 'con_observaciones',
            'review_notes' => $data['review_notes'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            ...($validate ? [
                'payment_reference' => trim($data['payment_reference']),
                'payment_date' => $data['payment_date'],
                'payment_amount' => $data['payment_amount'] ?? null,
            ] : []),
        ]);

        return back()->with('success', $data['action'] === 'validate' ? 'Inscripción validada.' : 'Se regresó al alumno con observaciones.');
    }

    /** Descarga un documento: Control Escolar o el propio alumno. */
    public function document(Request $request, EnrollmentRequest $enrollmentRequest, string $document): StreamedResponse
    {
        abort_unless(array_key_exists($document, EnrollmentRequest::DOCUMENTS), 404);

        $own = $request->user()->people?->studentProfile?->id === $enrollmentRequest->student_profile_id;
        abort_unless($own || $request->user()->can('academic-load.edit'), 403);

        $path = $enrollmentRequest->{EnrollmentRequest::DOCUMENTS[$document]};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
