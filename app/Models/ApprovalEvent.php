<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Paso del flujo de aprobación de Secretaría Académica (restricciones de
 * horario y criterios de evaluación): quién, cuándo y con qué comentario.
 */
class ApprovalEvent extends Model
{
    protected $fillable = [
        'user_id',
        'action',
        'comment',
        'snapshot',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
        ];
    }

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
