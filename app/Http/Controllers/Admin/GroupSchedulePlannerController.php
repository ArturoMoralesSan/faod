<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\ClassSchedule;
use App\Models\Space;
use App\Models\TeacherAvailability;
use App\Models\TeacherProfile;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tablero para armar el horario de un grupo: muestra, sobre la cuadrícula de
 * la semana, la disponibilidad aprobada del docente, sus clases en otros
 * grupos y los huecos del grupo. Los bloques se guardan con
 * ClassScheduleController, que valida los choques.
 */
class GroupSchedulePlannerController extends Controller
{
    public function show(AcademicGroup $group): Response
    {
        $group->load([
            'cohort.academicProgram:id,name,code',
            'academicPeriod:id,name,starts_at,ends_at',
            'studyPlan:id,name,version',
            'classSections.subject:id,code,name,theory_hours,practice_hours',
            'classSections.subject.knowledgeAreas:id,name',
            'classSections.teacher.people:id,first_name,paternal_surname,maternal_surname',
            'classSections.schedules.space:id,code,name',
        ]);

        $periodId = $group->academic_period_id;

        // Todas las clases del periodo: agenda de docentes y aulas.
        $periodSchedules = ClassSchedule::query()
            ->whereHas('classSection.group', fn ($q) => $q->where('academic_period_id', $periodId))
            ->with([
                'classSection:id,academic_group_id,subject_id,teacher_profile_id',
                'classSection.subject:id,name',
                'classSection.group:id,code',
            ])
            ->get();

        $slot = fn (ClassSchedule $s) => [
            'id' => $s->id,
            'day_of_week' => $s->day_of_week,
            'start_time' => substr($s->start_time, 0, 5),
            'end_time' => substr($s->end_time, 0, 5),
            'label' => $s->classSection?->subject?->name.' · Grupo '.$s->classSection?->group?->code,
            'group_id' => $s->classSection?->academic_group_id,
        ];

        $byTeacher = $periodSchedules
            ->filter(fn (ClassSchedule $s) => $s->classSection?->teacher_profile_id)
            ->groupBy(fn (ClassSchedule $s) => $s->classSection->teacher_profile_id);

        $availability = TeacherAvailability::query()
            ->where('status', 'aprobada')
            ->forPeriod($periodId)
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get(['teacher_profile_id', 'day_of_week', 'start_time', 'end_time'])
            ->groupBy('teacher_profile_id');

        $teachers = TeacherProfile::where('status', 'active')
            ->with(['people:id,first_name,paternal_surname,maternal_surname', 'knowledgeAreas:id'])
            ->get(['id', 'people_id'])
            ->map(fn (TeacherProfile $teacher) => [
                'id' => $teacher->id,
                'people' => $teacher->people,
                // Puede dar las materias que tengan alguna de sus áreas.
                'knowledge_area_ids' => $teacher->knowledgeAreas->pluck('id')->values(),
                // null: sin restricciones aprobadas, se le puede programar a cualquier hora.
                'availability' => $availability->has($teacher->id)
                    ? $availability[$teacher->id]->map(fn ($b) => [
                        'day_of_week' => $b->day_of_week,
                        'start_time' => substr($b->start_time, 0, 5),
                        'end_time' => substr($b->end_time, 0, 5),
                    ])->values()
                    : null,
                'busy' => ($byTeacher[$teacher->id] ?? collect())->map($slot)->values(),
            ]);

        $bySpace = $periodSchedules->whereNotNull('space_id')->groupBy('space_id');

        $spaces = Space::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'type'])
            ->map(fn (Space $space) => [
                ...$space->only('id', 'code', 'name', 'type'),
                'busy' => ($bySpace[$space->id] ?? collect())->map($slot)->values(),
            ]);

        return Inertia::render('admin/groups/Planner', [
            'group' => $group,
            'days' => ClassSchedule::DAYS,
            // Las horas del plan son del semestre: se reparten entre sus semanas.
            'weeks' => $this->weeks($group),
            'teachers' => $teachers,
            'spaces' => $spaces,
        ]);
    }

    /** Semanas de clase del periodo (16 si no tiene fechas). */
    private function weeks(AcademicGroup $group): int
    {
        $period = $group->academicPeriod;

        if (! $period?->starts_at || ! $period->ends_at) {
            return 16;
        }

        return max(1, (int) round($period->starts_at->diffInDays($period->ends_at) / 7));
    }
}
