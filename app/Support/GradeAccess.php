<?php

namespace App\Support;

use App\Models\ClassSection;
use App\Models\User;

/**
 * Quién puede ver y capturar las calificaciones de una materia.
 *
 * Captura solo el docente asignado a la materia (permiso grades.capture).
 * Control Escolar y administración consultan cualquier materia (grades.view).
 */
class GradeAccess
{
    public static function isTeacherOf(?User $user, ClassSection $section): bool
    {
        $teacherId = $user?->people?->teacherProfile?->id;

        return $teacherId !== null && $section->teacher_profile_id === $teacherId;
    }

    public static function canCapture(?User $user, ClassSection $section): bool
    {
        return $user !== null && $user->can('grades.capture') && self::isTeacherOf($user, $section);
    }

    public static function canView(?User $user, ClassSection $section): bool
    {
        return $user !== null && ($user->can('grades.view') || self::canCapture($user, $section));
    }

    public static function ensureCanCapture(?User $user, ClassSection $section): void
    {
        abort_unless(self::canCapture($user, $section), 403);
    }

    public static function ensureCanView(?User $user, ClassSection $section): void
    {
        abort_unless(self::canView($user, $section), 403);
    }
}
