<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassSection;
use App\Models\CourseEnrollment;
use App\Models\StudentEnrollment;
use App\Support\AcademicLoad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Control Escolar ajusta la carga académica de un alumno: agrega materias de
 * otro grupo (recursamiento de irregulares) o da de baja una materia.
 */
class CourseEnrollmentController extends Controller
{
    public function store(Request $request, StudentEnrollment $student): RedirectResponse
    {
        $data = $request->validate([
            'class_section_id' => ['required', 'exists:class_sections,id'],
            'type' => ['required', Rule::in(CourseEnrollment::TYPES)],
        ]);

        $section = ClassSection::with('subject:id,name')->findOrFail($data['class_section_id']);

        $alreadyPassed = CourseEnrollment::query()
            ->where('student_profile_id', $student->student_profile_id)
            ->where('status', 'aprobado')
            ->whereHas('classSection', fn ($q) => $q->where('subject_id', $section->subject_id))
            ->exists();

        if ($alreadyPassed) {
            throw ValidationException::withMessages(['class_section_id' => "El alumno ya aprobó {$section->subject->name}."]);
        }

        AcademicLoad::enroll($student->student_profile_id, $section, $data['type']);

        return back()->with('success', "Se agregó {$section->subject->name} a la carga del alumno.");
    }

    public function destroy(CourseEnrollment $course): RedirectResponse
    {
        if (in_array($course->status, ['aprobado', 'reprobado'], true)) {
            return back()->with('error', 'La materia ya tiene calificación final autorizada.');
        }

        AcademicLoad::drop($course);

        return back()->with('success', 'Materia dada de baja de la carga del alumno.');
    }
}
