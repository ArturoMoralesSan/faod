<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\Appointment;
use App\Models\Charge;
use App\Models\ClassSchedule;
use App\Models\ClassSection;
use App\Models\ClinicalSession;
use App\Models\ClinicEquipment;
use App\Models\ClinicIncident;
use App\Models\EvaluationPlan;
use App\Models\GradeCaptureWindow;
use App\Models\GradeReport;
use App\Models\InventoryItem;
use App\Models\InventoryLot;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Review;
use App\Models\ScheduleRestrictionSet;
use App\Models\StudentEnrollment;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\StudentScope;
use App\Support\TeacherScope;
use App\Support\TeachingLoad;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel de inicio: indicadores y listas según los permisos del usuario.
 */
class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $can = fn (string $permission) => $user->can($permission);

        $period = AcademicPeriod::current();

        return Inertia::render('Dashboard', [
            'period' => $period?->only('id', 'name'),
            'classesToday' => $this->classesToday($user, $period),
            'gradeCapture' => $period && ($can('my-classes.view') || $can('grades.view'))
                ? GradeCaptureWindow::where('academic_period_id', $period->id)->open()->get()
                    ->map(fn ($window) => ['label' => $window->label, 'closes_at' => $window->closes_at?->toIso8601String()])
                : [],
            'stats' => array_values(array_filter($this->stats($can, $user))),
            'todayAppointments' => $can('appointments.view')
                ? Appointment::query()
                    ->tap(fn ($q) => StudentScope::apply($q, StudentScope::studentId($user)))
                    ->whereDate('date', today())
                    ->whereIn('status', ['programada', 'confirmada', 'atendida'])
                    ->with([
                        'patient.people:id,first_name,paternal_surname,maternal_surname',
                        'clinic:id,name',
                        'space:id,code',
                    ])
                    ->orderBy('start_time')
                    ->limit(10)
                    ->get()
                : null,
            'todaySessions' => $can('clinical-sessions.view')
                ? ClinicalSession::query()
                    ->whereDate('date', today())
                    ->where('status', '!=', 'cancelada')
                    ->with(['clinic:id,name', 'space:id,code,name', 'group:id,code', 'supervisor.people:id,first_name,paternal_surname'])
                    ->orderBy('start_time')
                    ->limit(8)
                    ->get()
                : null,
            'openIncidents' => $can('clinic-incidents.view')
                ? ClinicIncident::query()
                    ->whereNotIn('status', ClinicIncident::CLOSED_STATUSES)
                    ->with('clinic:id,name')
                    ->latest('occurred_at')
                    ->limit(6)
                    ->get(['id', 'clinic_id', 'title', 'severity', 'status', 'occurred_at'])
                : null,
            'maintenanceDue' => $can('clinics.view')
                ? ClinicEquipment::query()
                    ->whereNotIn('status', ['baja'])
                    ->whereDate('next_maintenance_at', '<=', today()->addDays(15))
                    ->with('clinic:id,name')
                    ->orderBy('next_maintenance_at')
                    ->limit(6)
                    ->get(['id', 'clinic_id', 'code', 'name', 'next_maintenance_at'])
                : null,
        ]);
    }

    /**
     * Clases de hoy: las que da el docente o las de los grupos del alumno, en
     * el periodo vigente. null = el usuario no es docente ni alumno.
     */
    private function classesToday(User $user, ?AcademicPeriod $period): ?array
    {
        $people = $user->people;
        $teacherId = $user->can('my-classes.view') ? $people?->teacherProfile?->id : null;
        $studentId = $user->can('my-schedule.view') ? $people?->studentProfile?->id : null;

        if (! $teacherId && ! $studentId) {
            return null;
        }

        if (! $period) {
            return [];
        }

        return ClassSchedule::query()
            ->where('day_of_week', today()->dayOfWeekIso)
            ->whereHas('classSection', fn ($q) => $q
                ->whereHas('group', fn ($q) => $q->where('academic_period_id', $period->id))
                ->when($teacherId, fn ($q) => $q->where('teacher_profile_id', $teacherId))
                ->when(! $teacherId, fn ($q) => $q->whereHas('group.students', fn ($q) => $q->whereKey($studentId))))
            ->with([
                'space:id,code',
                'classSection:id,subject_id,academic_group_id,teacher_profile_id',
                'classSection.subject:id,name',
                'classSection.group:id,code',
                'classSection.teacher.people:id,first_name,paternal_surname',
            ])
            ->orderBy('start_time')
            ->get()
            ->map(fn (ClassSchedule $schedule) => [
                'id' => $schedule->id,
                'start' => substr((string) $schedule->start_time, 0, 5),
                'end' => substr((string) $schedule->end_time, 0, 5),
                'subject' => $schedule->classSection->subject?->name,
                'group' => $schedule->classSection->group?->code,
                'space' => $schedule->space?->code,
                // El alumno ve quién la da; el docente, el enlace a la materia.
                'teacher' => $teacherId ? null : (trim(($schedule->classSection->teacher?->people?->first_name ?? '').' '.($schedule->classSection->teacher?->people?->paternal_surname ?? '')) ?: null),
                'url' => $teacherId ? route('admin.courses.show', $schedule->class_section_id) : null,
            ])
            ->all();
    }

    /**
     * Indicadores visibles para el usuario (null = sin permiso).
     *
     * @return array<int, array{label: string, value: int, url: string, icon: string, tone?: string}|null>
     */
    private function stats(callable $can, User $user): array
    {
        $periodId = AcademicPeriod::current()?->id;
        $teacherId = $user->people?->teacherProfile?->id;

        return [
            $can('students.view') ? [
                'label' => 'Alumnos activos',
                'value' => StudentEnrollment::where('status', 'activo')->distinct('student_profile_id')->count('student_profile_id'),
                'url' => route('admin.students.index'),
                'icon' => 'GraduationCap',
            ] : null,
            $can('teachers.view') ? [
                'label' => 'Docentes activos',
                'value' => TeacherProfile::where('status', 'active')->count(),
                'url' => route('admin.teachers.index'),
                'icon' => 'UserRoundCheck',
            ] : null,
            $can('groups.view') && $periodId ? [
                'label' => 'Grupos del periodo',
                'value' => AcademicGroup::where('academic_period_id', $periodId)->count(),
                'url' => route('admin.groups.index'),
                'icon' => 'CalendarClock',
            ] : null,
            $can('appointments.view') ? [
                'label' => 'Citas de hoy',
                'value' => Appointment::query()
                    ->tap(fn ($q) => StudentScope::apply($q, StudentScope::studentId($user)))
                    ->whereDate('date', today())
                    ->whereIn('status', Appointment::ACTIVE_STATUSES)
                    ->count(),
                'url' => route('admin.appointments.index'),
                'icon' => 'CalendarRange',
            ] : null,
            $can('reviews.view') ? [
                'label' => 'Revisiones pendientes',
                'value' => collect(Review::REVIEWABLE_TYPES)->sum(fn ($class) => $class::where('review_status', 'pendiente')->count()),
                'url' => route('admin.reviews.index'),
                'icon' => 'ClipboardList',
                'tone' => 'alert',
            ] : null,
            $can('patients.view') ? [
                'label' => 'Pacientes activos',
                'value' => Patient::query()
                    ->tap(fn ($q) => TeacherScope::apply($q, TeacherScope::teacherId($user)))
                    ->tap(fn ($q) => StudentScope::apply($q, StudentScope::studentId($user)))
                    ->where('status', 'activo')
                    ->count(),
                'url' => route('admin.patients.index'),
                'icon' => 'Contact',
            ] : null,
            $can('clinical-sessions.view') ? [
                'label' => 'Sesiones clínicas hoy',
                'value' => ClinicalSession::whereDate('date', today())->where('status', '!=', 'cancelada')->count(),
                'url' => route('admin.clinical-sessions.index'),
                'icon' => 'CalendarCheck',
            ] : null,
            $can('clinic-incidents.view') ? [
                'label' => 'Incidencias abiertas',
                'value' => ClinicIncident::whereNotIn('status', ClinicIncident::CLOSED_STATUSES)->count(),
                'url' => route('admin.clinic-incidents.index'),
                'icon' => 'TriangleAlert',
                'tone' => 'alert',
            ] : null,
            $can('inventory.view') ? [
                'label' => 'Artículos bajo el mínimo',
                'value' => InventoryItem::lowStock()->count(),
                'url' => route('admin.inventory.index', ['alert' => 'low']),
                'icon' => 'Package',
                'tone' => 'alert',
            ] : null,
            $can('inventory.view') ? [
                'label' => 'Lotes por caducar',
                'value' => InventoryLot::expiringWithin(InventoryItemController::EXPIRATION_ALERT_DAYS)->count(),
                'url' => route('admin.inventory.index', ['alert' => 'expiring']),
                'icon' => 'TriangleAlert',
                'tone' => 'alert',
            ] : null,
            $can('payments.view') ? [
                'label' => 'Cobrado hoy',
                'value' => (int) round(Payment::whereNull('cancelled_at')->whereDate('paid_at', today())->sum('amount')),
                'url' => route('admin.finance.payments.index', ['date_from' => today()->toDateString()]),
                'icon' => 'Banknote',
                'format' => 'money',
            ] : null,
            $can('charges.view') ? [
                'label' => 'Adeudos vencidos',
                'value' => (int) round((float) Charge::overdue()->selectRaw('coalesce(sum(amount - discount_amount - paid_amount), 0) as total')->value('total')),
                'url' => route('admin.finance.charges.index', ['status' => 'vencido']),
                'icon' => 'Receipt',
                'tone' => 'alert',
                'format' => 'money',
            ] : null,
            // Docente: su carga de la semana y las materias que todavía no puede calificar.
            $can('my-classes.view') && $teacherId && $periodId ? [
                'label' => 'Mis horas de clase por semana',
                'value' => (new TeachingLoad(TeacherProfile::find($teacherId), AcademicPeriod::find($periodId)))->summary()['weekly_hours'],
                'url' => route('admin.my-teaching-load.index'),
                'icon' => 'CalendarClock',
            ] : null,
            $can('my-classes.view') && $teacherId ? [
                'label' => 'Materias sin criterios aprobados',
                'value' => ClassSection::where('teacher_profile_id', $teacherId)
                    ->withoutApprovedCriteria()
                    ->whereHas('group.academicPeriod', fn ($q) => $q->notEnded())
                    ->count(),
                'url' => route('admin.my-classes.index'),
                'icon' => 'BookOpenCheck',
                'tone' => 'alert',
            ] : null,
            // Control Escolar: actas que esperan su autorización o una corrección.
            $can('grades.authorize') ? [
                'label' => 'Actas por autorizar',
                'value' => GradeReport::where('status', 'enviada')->count(),
                'url' => route('admin.grade-reports.index', ['status' => 'enviada']),
                'icon' => 'FileCheck2',
                'tone' => 'alert',
            ] : null,
            $can('grades.authorize') ? [
                'label' => 'Correcciones de acta solicitadas',
                'value' => GradeReport::where('status', 'correccion_solicitada')->count(),
                'url' => route('admin.grade-reports.index', ['status' => 'correccion_solicitada']),
                'icon' => 'TriangleAlert',
                'tone' => 'alert',
            ] : null,
            // Secretaría Académica: lo que espera su aprobación.
            $can('schedule-restrictions.review') ? [
                'label' => 'Restricciones por aprobar',
                'value' => ScheduleRestrictionSet::where('status', 'enviada')->count(),
                'url' => route('admin.schedule-restrictions.index', ['status' => 'enviada']),
                'icon' => 'CalendarClock',
                'tone' => 'alert',
            ] : null,
            $can('evaluation-plans.review') ? [
                'label' => 'Criterios por aprobar',
                'value' => EvaluationPlan::where('status', 'enviada')->count(),
                'url' => route('admin.evaluation-plans.index', ['status' => 'enviada']),
                'icon' => 'ListChecks',
                'tone' => 'alert',
            ] : null,
            $can('schedule-restrictions.review') || $can('evaluation-plans.review')
                ? $this->reportedErrors($can)
                : null,
            $can('users.view') ? [
                'label' => 'Cuentas desactivadas',
                'value' => User::where('is_active', false)->count(),
                'url' => route('admin.users.index'),
                'icon' => 'Users',
            ] : null,
        ];
    }

    /** Errores que reportaron los docentes en restricciones o criterios ya aprobados. */
    private function reportedErrors(callable $can): array
    {
        $plans = $can('evaluation-plans.review') ? EvaluationPlan::where('status', 'correccion_solicitada')->count() : 0;
        $sets = $can('schedule-restrictions.review') ? ScheduleRestrictionSet::where('status', 'correccion_solicitada')->count() : 0;

        return [
            'label' => 'Errores reportados por docentes',
            'value' => $plans + $sets,
            // Lleva a donde hay más pendientes.
            'url' => $plans >= $sets && $can('evaluation-plans.review')
                ? route('admin.evaluation-plans.index', ['status' => 'correccion_solicitada'])
                : route('admin.schedule-restrictions.index', ['status' => 'correccion_solicitada']),
            'icon' => 'TriangleAlert',
            'tone' => 'alert',
        ];
    }
}
