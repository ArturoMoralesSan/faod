<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Criterio de evaluación de una materia con su porcentaje (p. ej. Exámenes 40 %).
 */
class EvaluationCriterion extends Model
{
    use LogsActivity;

    protected $table = 'evaluation_criteria';

    /** Teórica: exámenes, trabajos, exposiciones. Clínica: prácticas, procedimientos, competencias. */
    public const MODALITIES = ['teorica', 'clinica'];

    protected $fillable = [
        'class_section_id',
        'name',
        'modality',
        'weight',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'weight' => 'float',
        ];
    }

    public function classSection(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class)->orderBy('partial')->orderBy('id');
    }

    public function activityLabel(): string
    {
        return $this->name.' ('.rtrim(rtrim(number_format($this->weight, 2), '0'), '.').' %) · '.$this->classSection?->label();
    }
}
