<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicPeriod extends Model
{
    protected $fillable = [
        'code',
        'name',
        'type',
        'starts_at',
        'ends_at',
        'is_current',
        'enrollment_starts_at',
        'enrollment_ends_at',
        'enrollment_slot_minutes',
    ];

    /** Ordinario (semestre) o intersemestral (verano / invierno). */
    public const TYPES = ['ordinario', 'intersemestral'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'is_current' => 'boolean',
            'enrollment_starts_at' => 'date',
            'enrollment_ends_at' => 'date',
            'enrollment_slot_minutes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Solo puede existir un periodo vigente.
        static::saving(function (AcademicPeriod $period) {
            if ($period->is_current) {
                static::query()
                    ->whereKeyNot($period->getKey())
                    ->where('is_current', true)
                    ->update(['is_current' => false]);
            }
        });
    }

    public static function current(): ?self
    {
        return static::where('is_current', true)->first();
    }

    /** Periodo que contiene la fecha dada. */
    /** Periodos que no han terminado: el vigente y los próximos. */
    public function scopeNotEnded(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', today()));
    }

    public static function forDate(string $date): ?self
    {
        return static::query()
            ->whereDate('starts_at', '<=', $date)
            ->whereDate('ends_at', '>=', $date)
            ->first();
    }

    /** Hoy está abierta la selección de grupo para los alumnos. */
    public function enrollmentIsOpen(): bool
    {
        return $this->enrollment_starts_at !== null
            && $this->enrollment_ends_at !== null
            && today()->betweenIncluded($this->enrollment_starts_at, $this->enrollment_ends_at);
    }

    /** Periodo con la selección de grupo abierta hoy (el más reciente). */
    public static function openForEnrollment(): ?self
    {
        return static::query()
            ->whereDate('enrollment_starts_at', '<=', today())
            ->whereDate('enrollment_ends_at', '>=', today())
            ->orderByDesc('starts_at')
            ->first();
    }

    public function enrollmentSlots(): HasMany
    {
        return $this->hasMany(EnrollmentSlot::class)->orderBy('position');
    }

    public function enrollmentRequests(): HasMany
    {
        return $this->hasMany(EnrollmentRequest::class);
    }

    /** Periodos de captura de calificaciones que activa Control Escolar. */
    public function gradeCaptureWindows(): HasMany
    {
        return $this->hasMany(GradeCaptureWindow::class)->orderByRaw('partial is null')->orderBy('partial');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(AcademicGroup::class);
    }

    public function universityRegistrations(): HasMany
    {
        return $this->hasMany(UniversityRegistration::class);
    }
}
