<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassSection;
use App\Models\EvaluationCriterion;
use App\Support\GradeAccess;
use App\Support\GradeWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Criterios de evaluación de la materia y sus porcentajes (deben sumar 100 %).
 */
class EvaluationCriterionController extends Controller
{
    /** Criterios sugeridos para empezar; el docente los ajusta. */
    public const TEMPLATE = [
        ['Exámenes', 'teorica', 40],
        ['Prácticas', 'clinica', 30],
        ['Trabajos', 'teorica', 20],
        ['Participación', 'teorica', 10],
    ];

    public function store(Request $request, ClassSection $classSection): RedirectResponse
    {
        $this->authorizeCapture($request, $classSection);

        $data = $this->validated($request, $classSection);
        $data['sort'] = (int) $classSection->criteria()->max('sort') + 1;

        $classSection->criteria()->create($data);

        return back()->with('success', 'Criterio agregado.');
    }

    /** Carga los criterios sugeridos si la materia todavía no tiene ninguno. */
    public function template(Request $request, ClassSection $classSection): RedirectResponse
    {
        $this->authorizeCapture($request, $classSection);

        if ($classSection->criteria()->exists()) {
            return back()->with('error', 'La materia ya tiene criterios.');
        }

        foreach (self::TEMPLATE as $index => [$name, $modality, $weight]) {
            $classSection->criteria()->create(['name' => $name, 'modality' => $modality, 'weight' => $weight, 'sort' => $index + 1]);
        }

        return back()->with('success', 'Se cargaron los criterios sugeridos. Ajústalos a tu materia.');
    }

    public function update(Request $request, EvaluationCriterion $criterion): RedirectResponse
    {
        $this->authorizeCapture($request, $criterion->classSection);

        $criterion->update($this->validated($request, $criterion->classSection, $criterion));

        return back()->with('success', 'Criterio actualizado.');
    }

    public function destroy(Request $request, EvaluationCriterion $criterion): RedirectResponse
    {
        $this->authorizeCapture($request, $criterion->classSection);

        if ($criterion->evaluations()->exists()) {
            return back()->with('error', 'El criterio tiene evaluaciones: elimínalas primero.');
        }

        $criterion->delete();

        return back()->with('success', 'Criterio eliminado.');
    }

    private function authorizeCapture(Request $request, ClassSection $section): void
    {
        GradeAccess::ensureCanCapture($request->user(), $section);
        GradeWorkflow::ensureConfigEditable($section);
    }

    private function validated(Request $request, ClassSection $section, ?EvaluationCriterion $criterion = null): array
    {
        $others = (float) $section->criteria()
            ->when($criterion, fn ($q) => $q->whereKeyNot($criterion->id))
            ->sum('weight');

        $available = round(100 - $others, 2);

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'modality' => ['required', Rule::in(EvaluationCriterion::MODALITIES)],
            'weight' => ['required', 'numeric', 'gt:0', 'max:'.$available],
        ], [
            'weight.max' => "Con los demás criterios solo quedan {$available} % disponibles.",
        ]);
    }
}
