<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paso del flujo del acta: quién lo hizo, cuándo y con qué comentario.
 */
class GradeReportEvent extends Model
{
    public const ACTIONS = ['enviada', 'devuelta', 'autorizada', 'correccion_solicitada', 'correccion_rechazada', 'reabierta'];

    protected $fillable = [
        'grade_report_id',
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

    public function gradeReport(): BelongsTo
    {
        return $this->belongsTo(GradeReport::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
