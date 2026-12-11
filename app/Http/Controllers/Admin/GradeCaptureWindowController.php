<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\ClassSection;
use App\Models\GradeCaptureWindow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Control Escolar activa, programa y cierra los periodos de captura de
 * calificaciones (por parcial o la captura final con el envío del acta).
 */
class GradeCaptureWindowController extends Controller
{
    /**
     * Activa (sin fecha de inicio = desde ahora) o programa la captura de un
     * parcial o de la final. Si ya existía cerrada, la vuelve a activar.
     */
    public function store(Request $request, AcademicPeriod $period): RedirectResponse
    {
        $data = $request->validate([
            'partial' => ['nullable', 'integer', 'min:1', 'max:6'],
            ...$this->dateRules(),
        ], $this->dateMessages());

        $window = GradeCaptureWindow::firstOrNew([
            'academic_period_id' => $period->id,
            'partial' => $data['partial'] ?? null,
        ]);

        if ($window->exists && $window->state !== 'cerrado') {
            throw ValidationException::withMessages([
                'partial' => "La captura de {$window->label} ya está ".($window->state === 'abierto' ? 'abierta' : 'programada').'; cambia sus fechas o ciérrala.',
            ]);
        }

        $window->fill([
            'status' => 'abierto',
            'opens_at' => $data['opens_at'] ?? null,
            'closes_at' => $data['closes_at'] ?? null,
            'opened_at' => now(),
            'opened_by' => $request->user()->id,
            'closed_at' => null,
            'closed_by' => null,
        ])->save();

        return back()->with('success', $window->state === 'programado'
            ? "Captura de {$window->label} programada."
            : "Captura de {$window->label} activada.");
    }

    /** Cambia las fechas de una captura abierta o programada (sin inicio = abre ya). */
    public function update(Request $request, GradeCaptureWindow $window): RedirectResponse
    {
        $data = $request->validate($this->dateRules(), $this->dateMessages());

        if ($window->state === 'cerrado') {
            throw ValidationException::withMessages(['closes_at' => 'La captura está cerrada; actívala de nuevo.']);
        }

        $window->update([
            'opens_at' => $data['opens_at'] ?? null,
            'closes_at' => $data['closes_at'] ?? null,
        ]);

        return back()->with('success', "Fechas de la captura de {$window->label} actualizadas.");
    }

    /** Cierra la captura en este momento. */
    public function close(Request $request, GradeCaptureWindow $window): RedirectResponse
    {
        if ($window->state === 'cerrado') {
            throw ValidationException::withMessages(['partial' => "La captura de {$window->label} ya está cerrada."]);
        }

        $window->update([
            'status' => 'cerrado',
            'closed_at' => now(),
            'closed_by' => $request->user()->id,
        ]);

        return back()->with('success', "Captura de {$window->label} cerrada.");
    }

    /** Parciales que se pueden abrir: hasta el mayor número de parciales de las materias del periodo. */
    public static function partialOptions(AcademicPeriod $period): array
    {
        $max = (int) ClassSection::query()
            ->whereHas('group', fn ($q) => $q->where('academic_period_id', $period->id))
            ->max('partials');

        return range(1, max($max, 1));
    }

    private function dateRules(): array
    {
        return [
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after:now', function ($attribute, $value, $fail) {
                $opens = request()->input('opens_at');

                if ($value && $opens && strtotime($value) <= strtotime($opens)) {
                    $fail('La fecha de cierre debe ser posterior a la de inicio.');
                }
            }],
        ];
    }

    private function dateMessages(): array
    {
        return [
            'closes_at.after' => 'La fecha de cierre debe ser posterior a este momento.',
        ];
    }
}
