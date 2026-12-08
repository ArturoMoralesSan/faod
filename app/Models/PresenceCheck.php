<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Chequeo de permanencia del docente durante su horario de clase: se le avisa
 * por WhatsApp que acuda al checador escolar y Secretaría marca si checó.
 */
class PresenceCheck extends Model
{
    /** programada → enviada → checo | no_checo; no_checo puede quedar justificada. */
    public const STATUSES = ['programada', 'enviada', 'checo', 'no_checo', 'justificada'];

    /** Estados en los que se puede capturar (o corregir) si el docente checó. */
    public const MARKABLE = ['enviada', 'checo', 'no_checo'];

    /** Estados que el administrador puede justificar. */
    public const JUSTIFIABLE = ['no_checo'];

    protected $fillable = [
        'teacher_profile_id',
        'class_section_id',
        'date',
        'scheduled_at',
        'status',
        'phone',
        'sent_at',
        'sent_by',
        'checked_at',
        'notes',
        'reviewed_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class, 'teacher_profile_id');
    }

    public function classSection(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
