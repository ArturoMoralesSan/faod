<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Materia que cursa un alumno en un periodo (su carga académica).
 */
class CourseEnrollment extends Model
{
    use LogsActivity;

    /** Adelanto y regularización: materias cursadas en un intersemestral. */
    public const TYPES = ['ordinario', 'recursamiento', 'adelanto', 'regularizacion'];

    public const STATUSES = ['cursando', 'aprobado', 'reprobado', 'baja'];

    protected $fillable = [
        'student_profile_id',
        'class_section_id',
        'type',
        'status',
        'final_grade',
        'without_right',
    ];

    protected function casts(): array
    {
        return [
            'final_grade' => 'float',
            'without_right' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id');
    }

    public function classSection(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(EvaluationScore::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(ClassAttendanceRecord::class);
    }

    /** Sin las bajas: los alumnos que cuentan para la lista y el acta. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('course_enrollments.status', '!=', 'baja');
    }

    public function activityLabel(): string
    {
        $this->loadMissing('student.people:id,first_name,middle_name,paternal_surname,maternal_surname', 'classSection.subject:id,name', 'classSection.group:id,code,academic_period_id', 'classSection.group.academicPeriod:id,name');

        return collect([
            $this->student?->people?->full_name,
            $this->classSection?->subject?->name,
            $this->classSection?->group ? 'Grupo '.$this->classSection->group->code : null,
            $this->classSection?->group?->academicPeriod?->name,
        ])->filter()->implode(' · ');
    }
}
