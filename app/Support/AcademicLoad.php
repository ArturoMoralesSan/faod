<?php

namespace App\Support;

use App\Models\AcademicGroup;
use App\Models\ClassSection;
use App\Models\CourseEnrollment;
use App\Models\StudentProfile;

/**
 * Carga académica: el alumno de un grupo cursa todas las materias del grupo.
 *
 * Se genera sola al entrar al grupo (lo elija el alumno o lo asigne Control
 * Escolar) y al agregar una materia al grupo. Los recursamientos de alumnos
 * irregulares se agregan a mano desde el expediente del alumno.
 */
class AcademicLoad
{
    /** Ajusta la carga de todos los alumnos del grupo a sus materias. */
    public static function syncGroup(AcademicGroup $group): void
    {
        $group->loadMissing('classSections:id,academic_group_id', 'students:id');

        $studentIds = $group->students->pluck('id');
        $sectionIds = $group->classSections->pluck('id');

        foreach ($group->classSections as $section) {
            foreach ($studentIds as $studentId) {
                self::enroll($studentId, $section);
            }
        }

        // Quien ya no está en el grupo deja sus materias ordinarias.
        CourseEnrollment::query()
            ->whereIn('class_section_id', $sectionIds)
            ->where('type', 'ordinario')
            ->whereNotIn('student_profile_id', $studentIds)
            ->get()
            ->each(fn (CourseEnrollment $course) => self::drop($course));
    }

    /** Inscribe al alumno en la materia (si ya la tenía dada de baja, la reactiva). */
    public static function enroll(int|StudentProfile $student, ClassSection $section, string $type = 'ordinario'): CourseEnrollment
    {
        $course = CourseEnrollment::firstOrCreate(
            [
                'student_profile_id' => $student instanceof StudentProfile ? $student->id : $student,
                'class_section_id' => $section->id,
            ],
            ['type' => $type, 'status' => 'cursando'],
        );

        if ($course->status === 'baja') {
            $course->update(['status' => 'cursando']);
        }

        return $course;
    }

    /**
     * Quita la materia de la carga. Si ya tiene calificaciones o asistencias
     * se conserva como baja para no perder el registro.
     */
    public static function drop(CourseEnrollment $course): void
    {
        if ($course->scores()->exists() || $course->attendanceRecords()->exists()) {
            $course->update(['status' => 'baja']);

            return;
        }

        $course->delete();
    }

    /** El grupo todavía tiene lugar (sin cupo definido, siempre). */
    public static function hasRoom(AcademicGroup $group, int $extra = 1): bool
    {
        return $group->capacity === null || $group->students()->count() + $extra <= $group->capacity;
    }
}
