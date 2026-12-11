<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Brigada extramuros: promoción y prevención de salud bucal fuera de la
 * Facultad (escuelas, colonias, fraccionamientos), normalmente con la Unidad
 * Móvil Dental. Registra a quién se llegó, cuántos pacientes se atendieron y
 * qué alumnos participaron.
 */
class OutreachBrigade extends Model
{
    use HasAttachments, LogsActivity, SoftDeletes;

    /** Pláticas, atención dental o ambas. */
    public const TYPES = ['platicas', 'atencion', 'mixta'];

    public const STATUSES = ['programada', 'realizada', 'cancelada'];

    protected $fillable = [
        'title',
        'type',
        'status',
        'date',
        'start_time',
        'end_time',
        'place',
        'municipality',
        'audience',
        'mobile_unit',
        'coordinator_id',
        'people_reached',
        'patients_attended',
        'services',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'mobile_unit' => 'boolean',
            'people_reached' => 'integer',
            'patients_attended' => 'integer',
        ];
    }

    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class, 'coordinator_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(StudentProfile::class, 'outreach_brigade_student')->withTimestamps();
    }

    public function activityLabel(): string
    {
        return 'Brigada · '.$this->title;
    }
}
