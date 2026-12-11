<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassAttendanceRecord;
use App\Models\ClassSection;
use App\Models\EvaluationCondition;
use App\Models\EvaluationCriterion;
use App\Support\GradeAccess;
use App\Support\GradeCalculator;
use App\Support\GradeCapture;
use App\Support\GradeWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Materia de un grupo: lista de alumnos, asistencia, criterios, calificaciones y acta.
 */
class CourseController extends Controller
{
    public function show(Request $request, ClassSection $classSection): Response
    {
        GradeAccess::ensureCanView($request->user(), $classSection);

        $classSection->load([
            'subject:id,code,name,credits,theory_hours,practice_hours',
            'group:id,code,period_number,cohort_id,academic_period_id',
            'group.cohort:id,name,academic_program_id',
            'group.cohort.academicProgram:id,name',
            'group.academicPeriod:id,name',
            'teacher.people:id,first_name,middle_name,paternal_surname,maternal_surname',
            'schedules.space:id,code,name',
            'criteria',
            'evaluations',
            'conditions.criterion:id,name',
            'attendanceSessions.records:id,class_attendance_session_id,course_enrollment_id,status',
            'attendanceSessions.recorder:id,name',
        ]);

        $report = $classSection->report()->load([
            'submitter:id,name',
            'authorizer:id,name',
            'events.user:id,name',
        ]);

        $plan = $classSection->plan()->load([
            'submitter:id,name',
            'reviewer:id,name',
            'approvalEvents.user:id,name',
        ]);
        $classSection->setRelation('evaluationPlan', $plan);

        $calculator = new GradeCalculator($classSection);
        $rows = $calculator->rows();

        $finals = $rows->pluck('final')->filter(fn ($value) => $value !== null);
        $passing = GradeCalculator::passingGrade();

        return Inertia::render('admin/courses/Show', [
            'section' => $classSection,
            'report' => $report,
            'plan' => $plan,
            'rows' => $rows,
            'issues' => $calculator->issues(),
            'totalWeight' => $calculator->totalWeight(),
            'stats' => [
                'students' => $rows->count(),
                'average' => $finals->isEmpty() ? null : round($finals->avg(), 2),
                'passing' => $finals->filter(fn ($final) => $final >= $passing)->count(),
                // Reprobados incluye a los SD (sin derecho).
                'failing' => $finals->filter(fn ($final) => $final < $passing)->count() + $rows->where('without_right', true)->count(),
                'without_right' => $rows->where('without_right', true)->count(),
            ],
            'passingGrade' => $passing,
            'minAttendance' => GradeCalculator::minAttendance(),
            'modalities' => EvaluationCriterion::MODALITIES,
            'conditionTypes' => EvaluationCondition::TYPES,
            'attendanceStatuses' => ClassAttendanceRecord::STATUSES,
            'canCapture' => GradeAccess::canCapture($request->user(), $classSection),
            'capture' => GradeCapture::state($classSection),
            'canAuthorize' => $request->user()->can('grades.authorize'),
            'canReviewPlan' => $request->user()->can('evaluation-plans.review'),
        ]);
    }

    /** Número de parciales de la materia. */
    public function update(Request $request, ClassSection $classSection): RedirectResponse
    {
        GradeAccess::ensureCanCapture($request->user(), $classSection);
        GradeWorkflow::ensureConfigEditable($classSection);

        $data = $request->validate([
            'partials' => ['required', 'integer', 'min:1', 'max:6', 'gte:'.(int) $classSection->evaluations()->max('partial')],
        ], [
            'partials.gte' => 'Hay evaluaciones en un parcial mayor; muévelas o elimínalas primero.',
        ]);

        $classSection->update($data);

        return back()->with('success', 'Parciales actualizados.');
    }
}
