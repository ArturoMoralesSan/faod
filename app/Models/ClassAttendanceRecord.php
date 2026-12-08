<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassAttendanceRecord extends Model
{
    /** Retardo y justificada cuentan como asistencia. */
    public const STATUSES = ['presente', 'retardo', 'falta', 'justificada'];

    public const COUNTS_AS_PRESENT = ['presente', 'retardo', 'justificada'];

    protected $fillable = [
        'class_attendance_session_id',
        'course_enrollment_id',
        'status',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassAttendanceSession::class, 'class_attendance_session_id');
    }

    public function courseEnrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class);
    }
}
