<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Condición que el docente pone a su materia para tener derecho a calificación.
 * Quien no la cumple queda "SD" (sin derecho) y la materia cuenta como reprobada.
 *
 * - asistencia: porcentaje mínimo de asistencia.
 * - criterio: promedio mínimo en un criterio (p. ej. Prácticas ≥ 6).
 * - modalidad: promedio mínimo en la evaluación teórica o en la clínica.
 */
class EvaluationCondition extends Model
{
    use LogsActivity;

    public const TYPES = ['asistencia', 'criterio', 'modalidad'];

    protected $fillable = [
        'class_section_id',
        'type',
        'evaluation_criterion_id',
        'modality',
        'minimum',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'minimum' => 'float',
        ];
    }

    public function classSection(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class);
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(EvaluationCriterion::class, 'evaluation_criterion_id');
    }

    /** Texto de la condición, p. ej. "Asistencia mínima de 80 %". */
    public function summary(): string
    {
        $minimum = rtrim(rtrim(number_format($this->minimum, 2), '0'), '.');

        return match ($this->type) {
            'asistencia' => "Asistencia mínima de {$minimum} %",
            'criterio' => "Mínimo {$minimum} en ".($this->criterion?->name ?? 'el criterio'),
            'modalidad' => "Mínimo {$minimum} en la evaluación ".($this->modality === 'clinica' ? 'clínica' : 'teórica'),
            default => $this->description ?? '',
        };
    }

    public function activityLabel(): string
    {
        return $this->summary().' · '.$this->classSection?->label();
    }
}
