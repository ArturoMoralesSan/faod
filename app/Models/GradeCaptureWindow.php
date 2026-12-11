<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Periodo de captura de calificaciones. Como la inscripción, tiene fechas de
 * inicio y cierre que se aplican solas; además Control Escolar lo activa o lo
 * cierra a mano en cualquier momento.
 *
 * - Con parcial: el docente captura solo las calificaciones de ese parcial.
 * - Sin parcial (captura final): todos los parciales y el envío del acta.
 */
class GradeCaptureWindow extends Model
{
    use LogsActivity;

    public const STATUSES = ['abierto', 'cerrado'];

    protected $fillable = [
        'academic_period_id',
        'partial',
        'status',
        'opens_at',
        'closes_at',
        'opened_at',
        'opened_by',
        'closed_at',
        'closed_by',
    ];

    protected $appends = ['is_open', 'state', 'label'];

    protected function casts(): array
    {
        return [
            'partial' => 'integer',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** Activo, ya empezó y no ha pasado la fecha de cierre. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'abierto')
            ->where(fn ($q) => $q->whereNull('opens_at')->orWhere('opens_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('closes_at')->orWhere('closes_at', '>', now()));
    }

    public function getIsOpenAttribute(): bool
    {
        return $this->state === 'abierto';
    }

    /** abierto, programado (empieza después) o cerrado (a mano o porque pasó la fecha). */
    public function getStateAttribute(): string
    {
        return match (true) {
            $this->status !== 'abierto', $this->closes_at?->isPast() => 'cerrado',
            $this->opens_at?->isFuture() => 'programado',
            default => 'abierto',
        };
    }

    public function getLabelAttribute(): string
    {
        return $this->partial ? "Parcial {$this->partial}" : 'Captura final';
    }

    /** Lo que permite capturar: un parcial dado o, la final, cualquiera. */
    public function covers(?int $partial): bool
    {
        return $this->partial === null || ($partial !== null && $this->partial === $partial);
    }

    public function activityLabel(): string
    {
        return 'Captura de calificaciones · '.$this->label.' · '.$this->academicPeriod?->name;
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
