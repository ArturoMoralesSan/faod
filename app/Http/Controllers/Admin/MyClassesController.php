<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\ClassSchedule;
use App\Models\ClassSection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Portal del docente: sus materias y grupos del periodo.
 */
class MyClassesController extends Controller
{
    public function index(Request $request): Response
    {
        $teacherId = $request->user()->people?->teacherProfile?->id;
        $periodId = $request->integer('academic_period_id') ?: AcademicPeriod::current()?->id;

        $sections = $teacherId && $periodId
            ? ClassSection::query()
                ->where('teacher_profile_id', $teacherId)
                ->whereHas('group', fn ($q) => $q->where('academic_period_id', $periodId))
                ->with([
                    'subject:id,code,name',
                    'group:id,code,period_number,cohort_id',
                    'group.cohort.academicProgram:id,name',
                    'schedules.space:id,code,name',
                    'gradeReport:id,class_section_id,status,folio',
                ])
                ->withCount(['courseEnrollments' => fn ($q) => $q->active()])
                ->get()
                ->sortBy(fn ($section) => [$section->group?->code, $section->subject?->name])
                ->values()
            : collect();

        return Inertia::render('admin/my-classes/Index', [
            'sections' => $sections,
            'days' => ClassSchedule::DAYS,
            'hasProfile' => (bool) $teacherId,
            'academicPeriodId' => $periodId,
            'periods' => AcademicPeriod::orderByDesc('starts_at')->get(['id', 'name']),
        ]);
    }
}
