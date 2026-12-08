<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Acta de calificaciones de una materia.
 *
 * captura → enviada (docente) → autorizada (Control Escolar) o devuelta a captura.
 * Una vez autorizada queda bloqueada; para corregirla el docente solicita la
 * corrección y Control Escolar reabre el acta (o rechaza la solicitud).
 */
class GradeReport extends Model
{
    use LogsActivity;

    public const STATUSES = ['captura', 'enviada', 'autorizada', 'correccion_solicitada'];

    protected $fillable = [
        'class_section_id',
        'folio',
        'status',
        'version',
        'submitted_by',
        'submitted_at',
        'authorized_by',
        'authorized_at',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'submitted_at' => 'datetime',
            'authorized_at' => 'datetime',
        ];
    }

    public function classSection(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(GradeReportEvent::class)->latest('id');
    }

    /** Las calificaciones solo se capturan o modifican en estado "captura". */
    public function isEditable(): bool
    {
        return $this->status === 'captura';
    }

    /** Siguiente folio consecutivo del año: A-2026-00001. */
    public static function nextFolio(): string
    {
        $prefix = 'A-'.now()->year.'-';
        $last = static::where('folio', 'like', $prefix.'%')->orderByDesc('folio')->value('folio');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 5, '0', STR_PAD_LEFT);
    }

    public function activityLabel(): string
    {
        return trim(($this->folio ? $this->folio.' · ' : 'Acta · ').$this->classSection?->label());
    }
}
