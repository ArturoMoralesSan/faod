<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Solicitud de inscripción del alumno al periodo: el grupo que eligió en su
 * turno, lo que declara (materias que adeuda, adelantadas o regularizadas en
 * intersemestral) y sus documentos, que valida Control Escolar. La cuota se
 * paga fuera del sistema: al validar, Control Escolar registra el folio del
 * ticket o ficha pagada.
 */
class EnrollmentRequest extends Model
{
    use LogsActivity;

    public const STATUSES = ['documentos_pendientes', 'en_revision', 'validada', 'con_observaciones'];

    /** Documento => columna. */
    public const DOCUMENTS = [
        'receipt' => 'receipt_path',
        'schedule_letter' => 'schedule_letter_path',
        'commitment' => 'commitment_path',
    ];

    protected $fillable = [
        'academic_period_id',
        'student_profile_id',
        'academic_group_id',
        'status',
        'owes_subjects',
        'owed_subjects_detail',
        'advanced_intersemestral',
        'advanced_detail',
        'regularized_intersemestral',
        'regularized_detail',
        'requires_commitment',
        'receipt_path',
        'schedule_letter_path',
        'commitment_path',
        'payment_reference',
        'payment_date',
        'payment_amount',
        'submitted_at',
        'documents_submitted_at',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
    ];

    protected function casts(): array
    {
        return [
            'owes_subjects' => 'boolean',
            'advanced_intersemestral' => 'boolean',
            'regularized_intersemestral' => 'boolean',
            'requires_commitment' => 'boolean',
            'payment_date' => 'date:Y-m-d',
            'payment_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'documents_submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'academic_period_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_profile_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class, 'academic_group_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return array<int, string> Documentos obligatorios para esta solicitud. */
    public function requiredDocuments(): array
    {
        return $this->requires_commitment
            ? ['receipt', 'schedule_letter', 'commitment']
            : ['receipt', 'schedule_letter'];
    }

    public function hasAllDocuments(): bool
    {
        foreach ($this->requiredDocuments() as $document) {
            if (! $this->{self::DOCUMENTS[$document]}) {
                return false;
            }
        }

        return true;
    }

    /** El alumno puede subir o reemplazar documentos. */
    public function acceptsDocuments(): bool
    {
        return in_array($this->status, ['documentos_pendientes', 'con_observaciones'], true);
    }

    public function activityLabel(): string
    {
        $this->loadMissing('student.people', 'period:id,name');

        return 'Inscripción · '.$this->student?->people?->full_name.' · '.$this->period?->name;
    }
}
