<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassSection;
use App\Models\EvaluationCondition;
use App\Models\EvaluationCriterion;
use App\Support\GradeAccess;
use App\Support\GradeWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Condiciones de evaluación que el docente pone a su materia. Quien no las
 * cumple queda SD (sin derecho) en el acta. Se bloquean junto con el acta.
 */
class EvaluationConditionController extends Controller
{
    public function store(Request $request, ClassSection $classSection): RedirectResponse
    {
        GradeAccess::ensureCanCapture($request->user(), $classSection);
        GradeWorkflow::ensureConfigEditable($classSection);

        $data = $request->validate([
            'type' => ['required', Rule::in(EvaluationCondition::TYPES)],
            'evaluation_criterion_id' => [
                'nullable',
                'required_if:type,criterio',
                Rule::exists('evaluation_criteria', 'id')->where('class_section_id', $classSection->id),
            ],
            'modality' => ['nullable', 'required_if:type,modalidad', Rule::in(EvaluationCriterion::MODALITIES)],
            'minimum' => ['required', 'numeric', 'min:0', $request->input('type') === 'asistencia' ? 'max:100' : 'max:10'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'evaluation_criterion_id.required_if' => 'Elige el criterio.',
            'modality.required_if' => 'Elige la modalidad.',
        ]);

        $classSection->conditions()->create([
            ...$data,
            'evaluation_criterion_id' => $data['type'] === 'criterio' ? $data['evaluation_criterion_id'] : null,
            'modality' => $data['type'] === 'modalidad' ? $data['modality'] : null,
        ]);

        return back()->with('success', 'Condición agregada.');
    }

    public function destroy(Request $request, EvaluationCondition $condition): RedirectResponse
    {
        GradeAccess::ensureCanCapture($request->user(), $condition->classSection);
        GradeWorkflow::ensureConfigEditable($condition->classSection);

        $condition->delete();

        return back()->with('success', 'Condición eliminada.');
    }
}
