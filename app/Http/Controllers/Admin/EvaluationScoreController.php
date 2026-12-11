<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassSection;
use App\Models\EvaluationScore;
use App\Support\GradeAccess;
use App\Support\GradeCapture;
use App\Support\GradeWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Captura de calificaciones (0 a 10). Guarda quién capturó y quién modificó cada una.
 * Solo se guardan cambios de parciales con su periodo de captura abierto (App\Support\GradeCapture).
 */
class EvaluationScoreController extends Controller
{
    public function update(Request $request, ClassSection $classSection): RedirectResponse
    {
        GradeAccess::ensureCanCapture($request->user(), $classSection);
        GradeWorkflow::ensureScoresEditable($classSection);

        $data = $request->validate([
            'scores' => ['required', 'array', 'max:5000'],
            'scores.*.evaluation_id' => ['required', 'integer'],
            'scores.*.course_enrollment_id' => ['required', 'integer'],
            'scores.*.score' => ['nullable', 'numeric', 'min:0', 'max:10'],
        ], [
            'scores.*.score.max' => 'Las calificaciones van de 0 a 10.',
            'scores.*.score.min' => 'Las calificaciones van de 0 a 10.',
        ]);

        $partials = $classSection->evaluations()->pluck('partial', 'id');
        $evaluations = $partials->keys()->all();
        $open = GradeCapture::state($classSection)['partials'];
        $closed = [];
        $courses = $classSection->courseEnrollments()->active()->pluck('id')->all();
        $userId = $request->user()->id;
        $changed = 0;

        DB::transaction(function () use ($data, $evaluations, $courses, $userId, $partials, $open, &$closed, &$changed, $classSection) {
            foreach ($data['scores'] as $item) {
                if (! in_array((int) $item['evaluation_id'], $evaluations, true) || ! in_array((int) $item['course_enrollment_id'], $courses, true)) {
                    throw ValidationException::withMessages(['scores' => 'Una calificación no corresponde a esta materia.']);
                }

                $score = EvaluationScore::firstOrNew([
                    'evaluation_id' => $item['evaluation_id'],
                    'course_enrollment_id' => $item['course_enrollment_id'],
                ]);

                $value = $item['score'] ?? null;
                $value = $value === null || $value === '' ? null : round((float) $value, 2);

                if ($value === null ? ! $score->exists : $score->exists && (float) $score->score === $value) {
                    continue;
                }

                // Parcial con la captura cerrada: no se guarda nada.
                $partial = (int) $partials[(int) $item['evaluation_id']];

                if (! in_array($partial, $open, true)) {
                    $closed[] = $partial;

                    continue;
                }

                if ($value === null) {
                    if ($score->exists) {
                        $score->delete();
                        $changed++;
                    }

                    continue;
                }

                $score->score = $value;
                $score->exists ? $score->updated_by = $userId : $score->captured_by = $userId;
                $score->save();
                $changed++;
            }

            if ($closed) {
                GradeCapture::ensurePartialsOpen($classSection, $closed);
            }
        });

        return back()->with('success', $changed ? "Se guardaron {$changed} calificaciones." : 'No hubo cambios.');
    }
}
