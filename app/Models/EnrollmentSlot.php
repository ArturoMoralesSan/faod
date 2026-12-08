<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Turno de inscripción: a partir de starts_at el alumno tiene los minutos del
 * periodo (20 por omisión) para elegir grupo. Se asignan por promedio.
 */
class EnrollmentSlot extends Model
{
    protected $fillable = [
        'academic_period_id',
        'student_profile_id',
        'starts_at',
        'position',
        'average',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'position' => 'integer',
            'average' => 'float',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'academic_period_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id');
    }

    public function endsAt(): CarbonInterface
    {
        return $this->starts_at->addMinutes($this->period?->enrollment_slot_minutes ?? 20);
    }

    public function isOpen(): bool
    {
        return now()->betweenIncluded($this->starts_at, $this->endsAt());
    }
}
