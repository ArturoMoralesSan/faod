<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Materia impartida a un grupo por un docente.
 */
class ClassSection extends Model
{
    protected $fillable = [
        'academic_group_id',
        'subject_id',
        'teacher_profile_id',
        'partials',
    ];

    protected function casts(): array
    {
        return [
            'partials' => 'integer',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class, 'academic_group_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class, 'teacher_profile_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class)
            ->orderBy('day_of_week')
            ->orderBy('start_time');
    }

    /** Carga académica: alumnos que cursan la materia (incluye recursamientos). */
    public function courseEnrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class);
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(EvaluationCriterion::class)->orderBy('sort')->orderBy('id');
    }

    public function conditions(): HasMany
    {
        return $this->hasMany(EvaluationCondition::class)->orderBy('id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class)->orderBy('partial')->orderBy('id');
    }

    public function attendanceSessions(): HasMany
    {
        return $this->hasMany(ClassAttendanceSession::class)->orderBy('date');
    }

    public function gradeReport(): HasOne
    {
        return $this->hasOne(GradeReport::class);
    }

    public function evaluationPlan(): HasOne
    {
        return $this->hasOne(EvaluationPlan::class);
    }

    /**
     * Materias que todavía no se pueden calificar: sin criterios o con
     * criterios que Secretaría Académica no ha aprobado nunca.
     */
    public function scopeWithoutApprovedCriteria(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q
            ->whereDoesntHave('evaluationPlan')
            ->orWhereHas('evaluationPlan', fn ($q) => $q->whereNull('approved_at')));
    }

    /** Configuración de evaluación (se crea en captura la primera vez que se pide). */
    public function plan(): EvaluationPlan
    {
        return $this->evaluationPlan()->firstOrCreate([], ['status' => 'captura']);
    }

    /** Acta de la materia (se crea en captura la primera vez que se pide). */
    public function report(): GradeReport
    {
        return $this->gradeReport()->firstOrCreate([], ['status' => 'captura']);
    }

    /** Materia · grupo · periodo, para el historial y los encabezados. */
    public function label(): string
    {
        $this->loadMissing('subject:id,code,name', 'group:id,code,academic_period_id', 'group.academicPeriod:id,name');

        return collect([
            $this->subject?->name,
            $this->group ? 'Grupo '.$this->group->code : null,
            $this->group?->academicPeriod?->name,
        ])->filter()->implode(' · ');
    }
}
