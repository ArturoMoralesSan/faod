<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\ClassSchedule;
use App\Support\TeachingLoad;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Docente: su horario y su carga horaria del periodo (horas por semana, por
 * día y por materia, grupos, alumnos y supervisión clínica).
 */
class MyTeachingLoadController extends Controller
{
    public function index(Request $request): Response
    {
        $teacher = $request->user()->people?->teacherProfile;
        $period = $request->integer('academic_period_id')
            ? AcademicPeriod::find($request->integer('academic_period_id'))
            : AcademicPeriod::current();

        $load = $teacher ? new TeachingLoad($teacher, $period) : null;

        return Inertia::render('admin/my-teaching/Index', [
            'hasProfile' => (bool) $teacher,
            'period' => $period?->only('id', 'name', 'starts_at', 'ends_at'),
            'periods' => AcademicPeriod::orderByDesc('starts_at')->get(['id', 'name']),
            'summary' => $load?->summary(),
            'sections' => $load?->sections() ?? [],
            'byDay' => $load?->days() ?? [],
            'availability' => $load?->approvedAvailability()->map(fn ($block) => [
                'id' => $block->id,
                'day_of_week' => $block->day_of_week,
                'start_time' => substr($block->start_time, 0, 5),
                'end_time' => substr($block->end_time, 0, 5),
            ])->values() ?? [],
            'days' => ClassSchedule::DAYS,
        ]);
    }
}
