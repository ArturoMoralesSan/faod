<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aprobación de Secretaría Académica para lo que configura el docente
 * (restricciones de horario del semestre y criterios de evaluación de la materia).
 *
 * 1. El docente captura y envía (enviada).
 * 2. Secretaría Académica lo aprueba o lo devuelve a captura con un comentario.
 * 3. Aprobado queda bloqueado. Si el docente se equivocó, reporta el error con
 *    su motivo (correccion_solicitada) y Secretaría lo reabre (vuelve a
 *    captura) o rechaza la solicitud (sigue aprobado).
 *
 * El modelo usa App\Models\Concerns\RequiresApproval.
 */
class ApprovalWorkflow
{
    public const STATUSES = ['captura', 'enviada', 'aprobada', 'correccion_solicitada'];

    public static function submit(Model $item, User $user, ?string $comment = null): void
    {
        self::expect($item, ['captura'], 'Ya se envió a Secretaría Académica.');

        if ($issues = $item->approvalIssues()) {
            throw ValidationException::withMessages(['approval' => implode(' ', $issues)]);
        }

        DB::transaction(function () use ($item, $user, $comment) {
            $item->update(['status' => 'enviada', 'submitted_by' => $user->id, 'submitted_at' => now()]);
            self::event($item, $user, 'enviada', $comment, $item->approvalSnapshot());
        });
    }

    public static function approve(Model $item, User $user, ?string $comment = null): void
    {
        self::expect($item, ['enviada'], 'Solo se aprueba lo que envió el docente.');

        DB::transaction(function () use ($item, $user, $comment) {
            $item->update([
                'status' => 'aprobada',
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'approved_at' => $item->approved_at ?? now(),
            ]);
            $item->onApproved($user);
            self::event($item, $user, 'aprobada', $comment, $item->approvalSnapshot());
        });
    }

    public static function returnToTeacher(Model $item, User $user, string $comment): void
    {
        self::expect($item, ['enviada'], 'Solo se devuelve lo que está enviado.');

        DB::transaction(function () use ($item, $user, $comment) {
            $item->update(['status' => 'captura', 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
            $item->onReopened();
            self::event($item, $user, 'devuelta', $comment);
        });
    }

    /** El docente reporta que se equivocó en algo ya aprobado. */
    public static function requestCorrection(Model $item, User $user, string $comment): void
    {
        self::expect($item, ['aprobada'], 'Solo se reporta un error de algo aprobado.');

        DB::transaction(function () use ($item, $user, $comment) {
            $item->update(['status' => 'correccion_solicitada']);
            self::event($item, $user, 'correccion_solicitada', $comment);
        });
    }

    public static function rejectCorrection(Model $item, User $user, string $comment): void
    {
        self::expect($item, ['correccion_solicitada'], 'No hay un reporte de error pendiente.');

        DB::transaction(function () use ($item, $user, $comment) {
            $item->update(['status' => 'aprobada', 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
            self::event($item, $user, 'correccion_rechazada', $comment);
        });
    }

    /** Vuelve a captura para que el docente corrija y lo envíe otra vez. */
    public static function reopen(Model $item, User $user, string $comment): void
    {
        self::expect($item, ['aprobada', 'correccion_solicitada'], 'Solo se reabre algo aprobado.');

        DB::transaction(function () use ($item, $user, $comment) {
            $item->update(['status' => 'captura', 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
            $item->onReopened();
            self::event($item, $user, 'reabierta', $comment);
        });
    }

    /** Ejecuta la acción de revisión de Secretaría Académica. */
    public static function review(Model $item, User $user, string $action, ?string $comment): string
    {
        match ($action) {
            'approve' => self::approve($item, $user, $comment),
            'return' => self::returnToTeacher($item, $user, (string) $comment),
            'reopen' => self::reopen($item, $user, (string) $comment),
            'reject_correction' => self::rejectCorrection($item, $user, (string) $comment),
        };

        return match ($action) {
            'approve' => 'Aprobado. Quedó bloqueado para el docente.',
            'return' => 'Devuelto al docente.',
            'reopen' => 'Reabierto: el docente puede corregir y volver a enviarlo.',
            'reject_correction' => 'Reporte de error rechazado: sigue aprobado.',
        };
    }

    public const REVIEW_ACTIONS = ['approve', 'return', 'reopen', 'reject_correction'];

    /** Las acciones que exigen comentario. */
    public static function commentRequired(string $action): bool
    {
        return $action !== 'approve';
    }

    private static function expect(Model $item, array $statuses, string $message): void
    {
        if (! in_array($item->status ?? 'captura', $statuses, true)) {
            throw ValidationException::withMessages(['approval' => $message]);
        }
    }

    private static function event(Model $item, User $user, string $action, ?string $comment, ?array $snapshot = null): void
    {
        $item->approvalEvents()->create([
            'user_id' => $user->id,
            'action' => $action,
            'comment' => $comment,
            'snapshot' => $snapshot,
        ]);
    }
}
