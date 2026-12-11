<?php

namespace App\Support;

use App\Models\ClassSection;
use App\Models\GradeCaptureWindow;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Periodos de captura de calificaciones que activa y cierra Control Escolar.
 *
 * El docente solo guarda calificaciones de un parcial con su periodo de
 * captura abierto (o la captura final abierta), y solo envía el acta con la
 * captura final abierta. Si Control Escolar le devolvió o reabrió el acta,
 * puede corregirla y enviarla aunque la captura esté cerrada.
 */
class GradeCapture
{
    /** Periodos de captura abiertos del periodo escolar de la materia. */
    public static function openWindows(ClassSection $section): Collection
    {
        $periodId = $section->group?->academic_period_id;

        return $periodId
            ? GradeCaptureWindow::query()->where('academic_period_id', $periodId)->open()->get()
            : collect();
    }

    /** Control Escolar devolvió o reabrió el acta: puede corregirse fuera del periodo de captura. */
    public static function isCorrection(ClassSection $section): bool
    {
        $last = $section->report()->events()->first();

        return $last !== null && in_array($last->action, ['devuelta', 'reabierta'], true);
    }

    /**
     * Resumen para la pantalla de la materia: qué parciales se pueden capturar
     * y si se puede enviar el acta.
     *
     * @return array{partials: list<int>, final: bool, correction: bool, windows: Collection}
     */
    public static function state(ClassSection $section): array
    {
        $windows = self::openWindows($section);
        $correction = self::isCorrection($section);
        $all = range(1, max($section->partials, 1));
        $final = $correction || $windows->contains(fn ($window) => $window->partial === null);

        return [
            'partials' => $final ? $all : $windows->pluck('partial')->filter()->intersect($all)->sort()->values()->all(),
            'final' => $final,
            'correction' => $correction,
            'windows' => $windows,
        ];
    }

    public static function canCapturePartial(ClassSection $section, ?int $partial): bool
    {
        return self::isCorrection($section)
            || self::openWindows($section)->contains(fn (GradeCaptureWindow $window) => $window->covers($partial));
    }

    /** @param  iterable<int>  $partials */
    public static function ensurePartialsOpen(ClassSection $section, iterable $partials): void
    {
        $closed = collect($partials)->unique()->reject(fn ($partial) => self::canCapturePartial($section, $partial))->sort();

        if ($closed->isNotEmpty()) {
            throw ValidationException::withMessages([
                'capture' => 'La captura de calificaciones del parcial '.$closed->implode(', ').' está cerrada. Control Escolar abre los periodos de captura.',
            ]);
        }
    }

    public static function ensureFinalOpen(ClassSection $section): void
    {
        if (! self::state($section)['final']) {
            throw ValidationException::withMessages([
                'report' => 'La captura final está cerrada: el acta se envía solo durante el periodo de captura que abre Control Escolar.',
            ]);
        }
    }
}
