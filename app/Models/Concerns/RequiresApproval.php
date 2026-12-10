<?php

namespace App\Models\Concerns;

use App\Models\ApprovalEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Algo que el docente captura y Secretaría Académica aprueba
 * (App\Support\ApprovalWorkflow).
 *
 * Columnas: status, submitted_by, submitted_at, reviewed_by, reviewed_at y approved_at.
 */
trait RequiresApproval
{
    public function initializeRequiresApproval(): void
    {
        $this->mergeFillable(['status', 'submitted_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'approved_at']);
        $this->mergeCasts(['submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'approved_at' => 'datetime']);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approvalEvents(): MorphMany
    {
        return $this->morphMany(ApprovalEvent::class, 'approvable')->latest('id');
    }

    /** Solo se modifica en captura. */
    public function isEditable(): bool
    {
        return ($this->status ?? 'captura') === 'captura';
    }

    /** Aprobado y vigente (también mientras el docente reporta un error). */
    public function isInForce(): bool
    {
        return in_array($this->status, ['aprobada', 'correccion_solicitada'], true);
    }

    /** Lo que falta para poder enviarlo a revisión. */
    abstract public function approvalIssues(): array;

    /** Copia de lo enviado o aprobado, para el historial. */
    abstract public function approvalSnapshot(): array;

    /** Se llama al aprobar (dentro de la transacción). */
    public function onApproved(User $reviewer): void {}

    /** Se llama al volver a captura, por devolución o reapertura. */
    public function onReopened(): void {}
}
