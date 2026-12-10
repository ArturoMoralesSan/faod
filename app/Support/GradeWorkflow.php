<?php

namespace App\Support;

use App\Models\ClassSection;
use App\Models\CourseEnrollment;
use App\Models\GradeReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Flujo del acta de calificaciones.
 *
 * 1. El docente captura y el sistema calcula los promedios.
 * 2. El docente envía el acta (enviada).
 * 3. Control Escolar la autoriza o la devuelve a captura con un comentario.
 * 4. Al autorizarla se asigna folio, se guardan las calificaciones finales en
 *    la carga del alumno (aprobado o reprobado) y el acta queda bloqueada.
 * 5. Para modificarla, el docente solicita una corrección con su motivo y
 *    Control Escolar la reabre (vuelve a captura) o la rechaza. Control
 *    Escolar también puede reabrirla directamente con un motivo.
 */
class GradeWorkflow
{
    public static function submit(ClassSection $section, User $user, ?string $comment = null): GradeReport
    {
        $report = $section->report();
        self::expect($report, ['captura'], 'El acta ya fue enviada.');

        $calculator = new GradeCalculator($section);

        if ($issues = $calculator->issues()) {
            throw ValidationException::withMessages(['report' => implode(' ', $issues)]);
        }

        return DB::transaction(function () use ($report, $user, $comment, $calculator) {
            $report->update(['status' => 'enviada', 'submitted_by' => $user->id, 'submitted_at' => now()]);
            self::event($report, $user, 'enviada', $comment, $calculator->snapshot());

            return $report;
        });
    }

    public static function authorize(ClassSection $section, User $user, ?string $comment = null): GradeReport
    {
        $report = $section->report();
        self::expect($report, ['enviada'], 'Solo se autoriza un acta enviada por el docente.');

        return DB::transaction(function () use ($report, $section, $user, $comment) {
            $calculator = new GradeCalculator($section);
            $passing = GradeCalculator::passingGrade();

            foreach ($calculator->rows() as $row) {
                // SD (sin derecho): sin calificación y cuenta como reprobada.
                CourseEnrollment::whereKey($row['course_enrollment_id'])->first()?->update([
                    'final_grade' => $row['final'],
                    'without_right' => $row['without_right'],
                    'status' => ! $row['without_right'] && $row['final'] !== null && $row['final'] >= $passing ? 'aprobado' : 'reprobado',
                ]);
            }

            $report->update([
                'status' => 'autorizada',
                'folio' => $report->folio ?? GradeReport::nextFolio(),
                'version' => $report->version + 1,
                'authorized_by' => $user->id,
                'authorized_at' => now(),
            ]);

            self::event($report, $user, 'autorizada', $comment, $calculator->snapshot());

            return $report;
        });
    }

    public static function returnToTeacher(ClassSection $section, User $user, string $comment): GradeReport
    {
        $report = $section->report();
        self::expect($report, ['enviada'], 'Solo se devuelve un acta enviada.');

        $report->update(['status' => 'captura']);
        self::event($report, $user, 'devuelta', $comment);

        return $report;
    }

    public static function requestCorrection(ClassSection $section, User $user, string $comment): GradeReport
    {
        $report = $section->report();
        self::expect($report, ['autorizada'], 'Solo se pide corrección de un acta autorizada.');

        $report->update(['status' => 'correccion_solicitada']);
        self::event($report, $user, 'correccion_solicitada', $comment);

        return $report;
    }

    public static function rejectCorrection(ClassSection $section, User $user, string $comment): GradeReport
    {
        $report = $section->report();
        self::expect($report, ['correccion_solicitada'], 'No hay una solicitud de corrección pendiente.');

        $report->update(['status' => 'autorizada']);
        self::event($report, $user, 'correccion_rechazada', $comment);

        return $report;
    }

    /**
     * Vuelve a captura un acta autorizada. Las calificaciones finales de los
     * alumnos se conservan hasta que el acta se autorice de nuevo.
     */
    public static function reopen(ClassSection $section, User $user, string $comment): GradeReport
    {
        $report = $section->report();
        self::expect($report, ['autorizada', 'correccion_solicitada'], 'Solo se reabre un acta autorizada.');

        $report->update(['status' => 'captura']);
        self::event($report, $user, 'reabierta', $comment);

        return $report;
    }

    /** Las calificaciones, criterios y evaluaciones solo cambian en captura. */
    public static function ensureEditable(ClassSection $section): void
    {
        if (! $section->report()->isEditable()) {
            throw ValidationException::withMessages([
                'report' => 'El acta ya fue enviada o autorizada: las calificaciones están bloqueadas.',
            ]);
        }
    }

    /**
     * Criterios, parciales y condiciones: solo con el acta en captura y la
     * configuración en captura (antes de enviarla a Secretaría Académica o
     * cuando ella la reabre porque el docente reportó un error).
     */
    public static function ensureConfigEditable(ClassSection $section): void
    {
        self::ensureEditable($section);

        if (! $section->plan()->isEditable()) {
            throw ValidationException::withMessages([
                'approval' => 'Los criterios ya se enviaron o aprobaron por Secretaría Académica. Si hay un error, repórtalo para que los reabra.',
            ]);
        }
    }

    /** Evaluaciones y calificaciones: después de que Secretaría Académica aprueba los criterios. */
    public static function ensureScoresEditable(ClassSection $section): void
    {
        self::ensureEditable($section);

        if (! $section->plan()->approved_at) {
            throw ValidationException::withMessages([
                'approval' => 'Secretaría Académica todavía no aprueba los criterios de evaluación de la materia.',
            ]);
        }
    }

    private static function expect(GradeReport $report, array $statuses, string $message): void
    {
        if (! in_array($report->status, $statuses, true)) {
            throw ValidationException::withMessages(['report' => $message]);
        }
    }

    private static function event(GradeReport $report, User $user, string $action, ?string $comment, ?array $snapshot = null): void
    {
        $report->events()->create([
            'user_id' => $user->id,
            'action' => $action,
            'comment' => $comment,
            'snapshot' => $snapshot,
        ]);
    }
}
