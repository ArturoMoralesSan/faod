<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\ClassSchedule;
use App\Models\CourseEnrollment;
use App\Models\EnrollmentRequest;
use App\Models\Setting;
use App\Models\StudentProfile;
use App\Support\AcademicHistory;
use App\Support\AcademicLoad;
use App\Support\PdfRenderer;
use App\Support\Uploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inscripción en línea del alumno (sustituye al formulario de Google).
 *
 * 1. En su turno (el mejor promedio elige primero) elige un grupo de su
 *    generación con lugares y declara si adeuda materias o cursó
 *    intersemestrales. La inscripción es única: no se cambia de grupo.
 * 2. Sube el recibo de la cuota interna, la carta de aceptación de horario
 *    firmada (el sistema la genera) y, si es su tercera oportunidad en una
 *    materia, la carta compromiso con identificaciones.
 * 3. Control Escolar valida los documentos o los regresa con observaciones.
 */
class MyEnrollmentController extends Controller
{
    public function index(Request $request): Response
    {
        $student = $request->user()->people?->studentProfile;
        $enrollment = $student?->activeEnrollment()->with(['academicProgram:id,name', 'cohort:id,name'])->first();
        $period = $this->period();

        $slot = $student && $period ? $period->enrollmentSlots()->where('student_profile_id', $student->id)->first() : null;
        $enrollmentRequest = $student && $period
            ? EnrollmentRequest::where('academic_period_id', $period->id)->where('student_profile_id', $student->id)->with('group:id,code', 'reviewer:id,name')->first()
            : null;

        $currentGroup = $student && $period
            ? $student->groups()->where('academic_period_id', $period->id)->first(['academic_groups.id', 'code'])
            : null;

        $owed = $student ? AcademicHistory::owedSubjects($student) : [];

        return Inertia::render('admin/my-enrollment/Index', [
            'hasProfile' => (bool) $student,
            'enrollment' => $enrollment,
            'period' => $period?->only('id', 'name', 'enrollment_starts_at', 'enrollment_ends_at', 'enrollment_slot_minutes'),
            'usesSlots' => (bool) $period?->enrollmentSlots()->exists(),
            'slot' => $slot ? ['starts_at' => $slot->starts_at, 'ends_at' => $slot->endsAt(), 'average' => $slot->average] : null,
            'canSelect' => $student && $period && $enrollment ? $this->selectionBlocker($student, $period) === null : false,
            'blocker' => $student && $period && $enrollment ? $this->selectionBlocker($student, $period) : null,
            'currentGroupId' => $currentGroup?->id,
            'request' => $enrollmentRequest ? [
                ...$enrollmentRequest->only(
                    'id', 'status', 'owes_subjects', 'owed_subjects_detail', 'advanced_intersemestral', 'advanced_detail',
                    'regularized_intersemestral', 'regularized_detail', 'requires_commitment', 'submitted_at', 'review_notes',
                    'payment_reference', 'payment_date',
                ),
                'group' => $enrollmentRequest->group,
                'documents' => collect(EnrollmentRequest::DOCUMENTS)->map(fn ($column) => (bool) $enrollmentRequest->{$column}),
                'required' => $enrollmentRequest->requiredDocuments(),
                'accepts_documents' => $enrollmentRequest->acceptsDocuments(),
            ] : null,
            'owed' => $owed,
            'intersemestral' => $student ? AcademicHistory::intersemestral($student) : [],
            'groups' => $student && $enrollment && $period ? $this->availableGroups($period, $enrollment->cohort_id) : [],
            'courses' => $student && $period ? $this->courses($student, $period) : [],
            'days' => ClassSchedule::DAYS,
            'history' => $student ? AcademicHistory::for($student) : null,
        ]);
    }

    public function select(Request $request, AcademicGroup $group): RedirectResponse
    {
        $student = $request->user()->people?->studentProfile;
        $enrollment = $student?->activeEnrollment;

        abort_unless($student && $enrollment, 403);

        $fail = fn (string $message) => throw ValidationException::withMessages(['group' => $message]);

        if ($blocker = $this->selectionBlocker($student, $group->academicPeriod)) {
            $fail($blocker);
        }

        if ($group->cohort_id !== $enrollment->cohort_id) {
            $fail('Ese grupo no corresponde a tu generación.');
        }

        $data = $request->validate([
            'owes_subjects' => ['required', 'boolean'],
            'owed_subjects_detail' => ['nullable', 'required_if:owes_subjects,true', 'string', 'max:2000'],
            'advanced_intersemestral' => ['required', 'boolean'],
            'advanced_detail' => ['nullable', 'required_if:advanced_intersemestral,true', 'string', 'max:2000'],
            'regularized_intersemestral' => ['required', 'boolean'],
            'regularized_detail' => ['nullable', 'required_if:regularized_intersemestral,true', 'string', 'max:2000'],
            'third_opportunity' => ['required', 'boolean'],
        ], [
            '*.required_if' => 'Escribe cuáles materias.',
        ]);

        // Tercera oportunidad: lo declara el alumno o el sistema ve 2 reprobadas sin aprobar.
        $thirdOpportunity = $data['third_opportunity']
            || collect(AcademicHistory::owedSubjects($student))->contains(fn ($owed) => $owed['attempts'] >= 2);

        DB::transaction(function () use ($student, $group, $data, $thirdOpportunity, $fail) {
            // Bloquea el grupo para que dos alumnos no tomen el último lugar a la vez.
            $group = AcademicGroup::whereKey($group->id)->lockForUpdate()->first();

            if (! AcademicLoad::hasRoom($group)) {
                $fail("El grupo {$group->code} ya no tiene lugares. Elige otro.");
            }

            EnrollmentRequest::create([
                'academic_period_id' => $group->academic_period_id,
                'student_profile_id' => $student->id,
                'academic_group_id' => $group->id,
                'status' => 'documentos_pendientes',
                'owes_subjects' => $data['owes_subjects'],
                'owed_subjects_detail' => $data['owes_subjects'] ? $data['owed_subjects_detail'] : null,
                'advanced_intersemestral' => $data['advanced_intersemestral'],
                'advanced_detail' => $data['advanced_intersemestral'] ? $data['advanced_detail'] : null,
                'regularized_intersemestral' => $data['regularized_intersemestral'],
                'regularized_detail' => $data['regularized_intersemestral'] ? $data['regularized_detail'] : null,
                'requires_commitment' => $thirdOpportunity,
                'submitted_at' => now(),
            ]);

            $group->students()->attach($student->id);
            AcademicLoad::syncGroup($group->fresh());
        });

        return back()->with('success', "Quedaste inscrito en el grupo {$group->code}. Ahora sube tus documentos.");
    }

    /** Sube o reemplaza un documento de la solicitud. */
    public function upload(Request $request, string $document): RedirectResponse
    {
        abort_unless(array_key_exists($document, EnrollmentRequest::DOCUMENTS), 404);

        $enrollmentRequest = $this->ownRequest($request);

        if (! $enrollmentRequest->acceptsDocuments()) {
            throw ValidationException::withMessages(['file' => 'Tus documentos ya están en revisión o validados.']);
        }

        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,heic'],
        ], [
            'file.max' => 'El archivo no debe pasar de 10 MB.',
        ]);

        $column = EnrollmentRequest::DOCUMENTS[$document];

        if ($enrollmentRequest->{$column}) {
            Storage::disk('local')->delete($enrollmentRequest->{$column});
        }

        $enrollmentRequest->{$column} = Uploads::store($request->file('file'), "enrollment-requests/{$enrollmentRequest->id}");

        // Con todos los documentos obligatorios pasa a revisión de Control Escolar.
        if ($enrollmentRequest->hasAllDocuments()) {
            $enrollmentRequest->status = 'en_revision';
            $enrollmentRequest->documents_submitted_at = now();
        }

        $enrollmentRequest->save();

        return back()->with('success', $enrollmentRequest->status === 'en_revision'
            ? 'Documentos completos. Control Escolar revisará tu inscripción.'
            : 'Documento cargado.');
    }

    /** Carta de aceptación de horario ya llenada, para imprimir y firmar. */
    public function scheduleLetter(Request $request): HttpResponse
    {
        $enrollmentRequest = $this->ownRequest($request)->load([
            'student.people', 'period',
            'group.cohort.academicProgram',
            'group.classSections.subject', 'group.classSections.teacher.people', 'group.classSections.schedules.space',
        ]);

        $html = view('grades.schedule-letter', [
            'request' => $enrollmentRequest,
            'days' => ClassSchedule::DAYS,
            'institution' => Setting::get('institution.name', 'Facultad de Odontología'),
            'university' => Setting::get('institution.university', ''),
            'generatedAt' => now(),
        ])->render();

        return PdfRenderer::render($html, 'carta-aceptacion-horario.pdf');
    }

    /** Motivo por el que el alumno no puede elegir grupo ahora; null si puede. */
    private function selectionBlocker(StudentProfile $student, AcademicPeriod $period): ?string
    {
        if (EnrollmentRequest::where('academic_period_id', $period->id)->where('student_profile_id', $student->id)->exists()
            || $student->groups()->where('academic_period_id', $period->id)->exists()) {
            return 'Ya estás inscrito en este periodo. Para cualquier cambio acude a Control Escolar.';
        }

        // Con calendario de inscripciones: solo en su turno.
        if ($period->enrollmentSlots()->exists()) {
            $slot = $period->enrollmentSlots()->with('period')->where('student_profile_id', $student->id)->first();

            if (! $slot) {
                return 'No tienes turno de inscripción en este periodo. Acude a Control Escolar.';
            }

            if (now()->lessThan($slot->starts_at)) {
                return 'Tu turno de inscripción es el '.$slot->starts_at->format('d/m/Y').' a las '.$slot->starts_at->format('H:i').'.';
            }

            if (now()->greaterThan($slot->endsAt())) {
                return 'Tu turno de inscripción ya terminó. Acude a Control Escolar.';
            }

            return null;
        }

        return $period->enrollmentIsOpen() ? null : 'La inscripción de este periodo no está abierta.';
    }

    private function ownRequest(Request $request): EnrollmentRequest
    {
        $student = $request->user()->people?->studentProfile;
        $period = $this->period();

        abort_unless($student && $period, 404);

        return EnrollmentRequest::where('academic_period_id', $period->id)
            ->where('student_profile_id', $student->id)
            ->firstOrFail();
    }

    /** Periodo con inscripción abierta o con turnos por venir; si no, el vigente. */
    private function period(): ?AcademicPeriod
    {
        return AcademicPeriod::openForEnrollment()
            ?? AcademicPeriod::query()
                ->where('type', 'ordinario')
                ->whereHas('enrollmentSlots', fn ($q) => $q->where('starts_at', '>=', today()->subDays(7)))
                ->orderByDesc('starts_at')
                ->first()
            ?? AcademicPeriod::current();
    }

    private function availableGroups(AcademicPeriod $period, ?int $cohortId): array
    {
        return AcademicGroup::query()
            ->where('academic_period_id', $period->id)
            ->where('cohort_id', $cohortId)
            ->withCount('students')
            ->with([
                'cohort.academicProgram:id,name',
                'classSections.subject:id,code,name',
                'classSections.teacher.people:id,first_name,paternal_surname,maternal_surname',
                'classSections.schedules.space:id,code,name',
            ])
            ->orderBy('code')
            ->get()
            ->all();
    }

    private function courses(StudentProfile $student, AcademicPeriod $period): array
    {
        return CourseEnrollment::query()
            ->where('student_profile_id', $student->id)
            ->whereHas('classSection.group', fn ($q) => $q->where('academic_period_id', $period->id))
            ->with([
                'classSection.subject:id,code,name,credits',
                'classSection.group:id,code',
                'classSection.teacher.people:id,first_name,paternal_surname,maternal_surname',
                'classSection.schedules.space:id,code,name',
            ])
            ->get()
            ->all();
    }
}
