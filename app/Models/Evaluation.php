<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Evaluación concreta de un criterio: examen, práctica, trabajo...
 */
class Evaluation extends Model
{
    use LogsActivity;

    protected $fillable = [
        'class_section_id',
        'evaluation_criterion_id',
        'partial',
        'name',
        'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'partial' => 'integer',
            'applied_at' => 'date',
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

    public function scores(): HasMany
    {
        return $this->hasMany(EvaluationScore::class);
    }

    public function activityLabel(): string
    {
        return $this->name.' (parcial '.$this->partial.') · '.$this->classSection?->label();
    }
}
