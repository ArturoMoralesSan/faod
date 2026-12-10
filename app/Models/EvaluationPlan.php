<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\RequiresApproval;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configuración de evaluación de una materia: criterios con sus porcentajes,
 * número de parciales y condiciones para tener derecho (SD). El docente la
 * captura y Secretaría Académica la aprueba; aprobada queda bloqueada y solo
 * se cambia si el docente reporta un error.
 *
 * Las evaluaciones y calificaciones se capturan después de la primera
 * aprobación, y el acta solo se envía con la configuración aprobada.
 */
class EvaluationPlan extends Model
{
    use LogsActivity;
    use RequiresApproval;

    protected $fillable = [
        'class_section_id',
    ];

    public function classSection(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class);
    }

    public function approvalIssues(): array
    {
        $section = $this->classSection;
        $criteria = $section->criteria()->get();
        $total = round((float) $criteria->sum('weight'), 2);

        if ($criteria->isEmpty()) {
            return ['Faltan los criterios de evaluación.'];
        }

        return abs($total - 100) > 0.001
            ? ['Los porcentajes suman '.rtrim(rtrim(number_format($total, 2), '0'), '.').' %; deben sumar 100 %.']
            : [];
    }

    public function approvalSnapshot(): array
    {
        $section = $this->classSection;

        return [
            'partials' => $section->partials,
            'criteria' => $section->criteria()->get()->map(fn (EvaluationCriterion $criterion) => [
                'name' => $criterion->name,
                'modality' => $criterion->modality,
                'weight' => $criterion->weight,
            ])->all(),
            'conditions' => $section->conditions()->with('criterion:id,name')->get()->map->summary()->all(),
        ];
    }

    public function activityLabel(): string
    {
        return 'Criterios de evaluación · '.$this->classSection?->label();
    }
}
