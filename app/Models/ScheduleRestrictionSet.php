<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\RequiresApproval;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Restricciones de horario de un docente para un semestre. El docente las
 * carga al inicio del semestre y Secretaría Académica las aprueba; aprobadas
 * quedan bloqueadas y solo se cambian si el docente reporta un error.
 *
 * Solo los horarios de un juego aprobado limitan la programación de clases
 * (TeacherAvailability::blocksFor).
 */
class ScheduleRestrictionSet extends Model
{
    use LogsActivity;
    use RequiresApproval;

    protected $fillable = [
        'teacher_profile_id',
        'academic_period_id',
    ];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class, 'teacher_profile_id');
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(TeacherAvailability::class)->orderBy('day_of_week')->orderBy('start_time');
    }

    public function approvalIssues(): array
    {
        $issues = [];

        if (! $this->blocks()->exists()) {
            $issues[] = 'Agrega al menos un horario.';
        }

        if ($this->academicPeriod?->ends_at && $this->academicPeriod->ends_at->lt(today())) {
            $issues[] = 'El semestre ya terminó.';
        }

        return $issues;
    }

    public function approvalSnapshot(): array
    {
        return [
            'blocks' => $this->blocks()->get()->map(fn (TeacherAvailability $block) => [
                'day_of_week' => $block->day_of_week,
                'start_time' => substr($block->start_time, 0, 5),
                'end_time' => substr($block->end_time, 0, 5),
                'reason' => $block->reason,
            ])->all(),
        ];
    }

    /** Los horarios aprobados empiezan a limitar la programación. */
    public function onApproved(User $reviewer): void
    {
        $this->blocks()->update(['status' => 'aprobada', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
    }

    /** En captura dejan de aplicar hasta que se aprueben de nuevo. */
    public function onReopened(): void
    {
        $this->blocks()->update(['status' => 'pendiente_revision']);
    }

    public function activityLabel(): string
    {
        $this->loadMissing('teacher.people', 'academicPeriod:id,name');

        return 'Restricciones de horario · '.($this->teacher?->people?->full_name ?? 'Docente').' · '.$this->academicPeriod?->name;
    }
}
