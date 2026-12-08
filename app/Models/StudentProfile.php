<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudentProfile extends Model
{
    use HasAttachments, SoftDeletes;

    protected $fillable = [
        'people_id',
        'registration_number',
        'status',
        'admission_date',
        'internal_notes',
    ];

    protected function casts(): array
    {
        return [
            'admission_date' => 'date',
        ];
    }

    public function people(): BelongsTo
    {
        return $this->belongsTo(People::class, 'people_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class)->latest('started_at');
    }

    public function activeEnrollment(): HasOne
    {
        return $this->hasOne(StudentEnrollment::class)
            ->where('status', 'activo')
            ->latestOfMany('started_at');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(AcademicGroup::class, 'academic_group_student')
            ->withTimestamps();
    }

    /** Carga académica de todos los periodos. */
    public function courseEnrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class);
    }

    /**
     * Irregular: reprobó una materia y todavía no la aprueba. Regular: lo demás.
     */
    public function scopeIrregular(Builder $query, bool $irregular = true): Builder
    {
        $pending = fn ($q) => $q
            ->where('course_enrollments.status', 'reprobado')
            ->whereNotExists(fn ($q) => $q
                ->selectRaw('1')
                ->from('course_enrollments as passed')
                ->join('class_sections as passed_sections', 'passed_sections.id', '=', 'passed.class_section_id')
                ->join('class_sections as failed_sections', 'failed_sections.id', '=', 'course_enrollments.class_section_id')
                ->whereColumn('passed.student_profile_id', 'course_enrollments.student_profile_id')
                ->whereColumn('passed_sections.subject_id', 'failed_sections.subject_id')
                ->where('passed.status', 'aprobado'));

        return $irregular
            ? $query->whereHas('courseEnrollments', $pending)
            : $query->whereDoesntHave('courseEnrollments', $pending);
    }

    public function isIrregular(): bool
    {
        return static::query()->whereKey($this->getKey())->irregular()->exists();
    }
}
