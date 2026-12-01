<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\PatientDiagnosis;
use App\Models\ProcedureMaterial;
use App\Models\TreatmentPlan;
use App\Models\TreatmentProcedure;
use App\Models\TreatmentStage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Quien navega con el rol alumno solo ve lo suyo: los pacientes que atiende
 * (aparece en una de sus citas, consultas, diagnósticos, planes o
 * procedimientos) y sus propias citas. Con cualquier otro rol no se filtra nada.
 */
class StudentScope
{
    /** Alumno a filtrar; null si no aplica. 0 si es alumno sin perfil (no ve nada). */
    public static function studentId(?User $user): ?int
    {
        if (! $user || $user->currentRole()?->name !== 'alumno') {
            return null;
        }

        return $user->people?->studentProfile?->id ?? 0;
    }

    public static function apply(Builder $query, ?int $studentId): Builder
    {
        if ($studentId === null) {
            return $query;
        }

        $mine = fn ($q) => $q->where('student_profile_id', $studentId);

        return match ($query->getModel()::class) {
            Patient::class => $query->where(fn ($q) => $q
                ->whereHas('appointments', $mine)
                ->orWhereHas('consultations', $mine)
                ->orWhereHas('diagnoses', $mine)
                ->orWhereHas('treatmentPlans', $mine)
                ->orWhereHas('treatmentProcedures', $mine)),
            Appointment::class => $query->where('student_profile_id', $studentId),
            default => $query,
        };
    }

    /** 404 si el registro (o el paciente al que pertenece) no es del alumno que navega. */
    public static function ensureVisible(Model $model, ?User $user): void
    {
        $studentId = self::studentId($user);

        if ($studentId === null) {
            return;
        }

        $target = $model instanceof Appointment ? $model : self::patientOf($model);

        if (! $target) {
            return;
        }

        abort_unless(self::apply($target->newQuery(), $studentId)->whereKey($target->getKey())->exists(), 404);
    }

    /** Paciente al que pertenece un registro clínico; null si no es clínico. */
    public static function patientOf(?Model $model): ?Patient
    {
        return match (true) {
            $model instanceof Patient => $model,
            $model instanceof TreatmentPlan,
            $model instanceof TreatmentProcedure,
            $model instanceof PatientDiagnosis,
            $model instanceof OdontogramEntry => $model->patient,
            $model instanceof TreatmentStage => $model->plan?->patient,
            $model instanceof ProcedureMaterial => $model->procedure?->patient,
            $model instanceof Attachment => self::patientOf($model->attachable),
            default => null,
        };
    }
}
