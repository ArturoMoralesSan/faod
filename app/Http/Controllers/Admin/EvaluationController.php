<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassSection;
use App\Models\Evaluation;
use App\Support\GradeAccess;
use App\Support\GradeCapture;
use App\Support\GradeWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Evaluaciones de la materia (examen, práctica, trabajo...) dentro de un criterio y un parcial.
 */
class EvaluationController extends Controller
{
    public function store(Request $request, ClassSection $classSection): RedirectResponse
    {
        $this->authorizeCapture($request, $classSection);

        $classSection->evaluations()->create($this->validated($request, $classSection));

        return back()->with('success', 'Evaluación agregada.');
    }

    public function update(Request $request, Evaluation $evaluation): RedirectResponse
    {
        $this->authorizeCapture($request, $evaluation->classSection);

        $data = $this->validated($request, $evaluation->classSection);

        // Mover calificaciones de parcial cambia los dos parciales.
        if ((int) $data['partial'] !== $evaluation->partial) {
            $this->ensureScoresOpen($evaluation, [$evaluation->partial, (int) $data['partial']]);
        }

        $evaluation->update($data);

        return back()->with('success', 'Evaluación actualizada.');
    }

    public function destroy(Request $request, Evaluation $evaluation): RedirectResponse
    {
        $this->authorizeCapture($request, $evaluation->classSection);
        $this->ensureScoresOpen($evaluation, [$evaluation->partial]);

        // Las calificaciones se borran una por una para que queden en el historial.
        $evaluation->scores()->get()->each->delete();
        $evaluation->delete();

        return back()->with('success', 'Evaluación eliminada.');
    }

    private function authorizeCapture(Request $request, ClassSection $section): void
    {
        GradeAccess::ensureCanCapture($request->user(), $section);
        GradeWorkflow::ensureScoresEditable($section);
    }

    /** Si la evaluación ya tiene calificaciones, sus parciales deben tener la captura abierta. */
    private function ensureScoresOpen(Evaluation $evaluation, array $partials): void
    {
        if ($evaluation->scores()->exists()) {
            GradeCapture::ensurePartialsOpen($evaluation->classSection, $partials);
        }
    }

    private function validated(Request $request, ClassSection $section): array
    {
        return $request->validate([
            'evaluation_criterion_id' => ['required', Rule::exists('evaluation_criteria', 'id')->where('class_section_id', $section->id)],
            'partial' => ['required', 'integer', 'min:1', 'max:'.$section->partials],
            'name' => ['required', 'string', 'max:120'],
            'applied_at' => ['nullable', 'date'],
        ]);
    }
}
