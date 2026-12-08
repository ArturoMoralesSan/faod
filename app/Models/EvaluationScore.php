<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Calificación de un alumno en una evaluación (0 a 10).
 */
class EvaluationScore extends Model
{
    use LogsActivity;

    protected $fillable = [
        'evaluation_id',
        'course_enrollment_id',
        'score',
        'captured_by',
        'updated_by',
    ];

    /** Quién capturó o cambió ya queda en el historial como usuario del cambio. */
    protected array $activityIgnore = ['captured_by', 'updated_by'];

    protected function casts(): array
    {
        return [
            'score' => 'float',
        ];
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    public function courseEnrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class);
    }

    public function capturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captured_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Alumno · evaluación · materia · grupo · periodo. */
    public function activityLabel(): string
    {
        $this->loadMissing('courseEnrollment.student.people:id,first_name,middle_name,paternal_surname,maternal_surname', 'evaluation:id,name,class_section_id');

        return collect([
            $this->courseEnrollment?->student?->people?->full_name,
            $this->evaluation?->name,
            $this->evaluation?->classSection?->label(),
        ])->filter()->implode(' · ');
    }
}
