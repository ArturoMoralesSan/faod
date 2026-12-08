<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\StudentEnrollment;
use App\Models\StudentProfile;
use App\Support\AcademicHistory;
use App\Support\GradeCalculator;
use App\Support\PdfRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Historial académico (kárdex) imprimible.
 */
class AcademicHistoryController extends Controller
{
    public function pdf(Request $request, StudentEnrollment $student): Response
    {
        return $this->render($request, $student->student, $student);
    }

    /** El del alumno que inició sesión. */
    public function mine(Request $request): Response
    {
        $profile = $request->user()->people?->studentProfile;
        abort_unless($profile, 404);

        return $this->render($request, $profile, $profile->activeEnrollment ?? $profile->enrollments()->first());
    }

    private function render(Request $request, StudentProfile $profile, ?StudentEnrollment $enrollment): Response
    {
        $profile->loadMissing('people');
        $enrollment?->loadMissing('academicProgram:id,name', 'cohort:id,name');

        $html = view('grades.history', [
            'student' => $profile,
            'enrollment' => $enrollment,
            'history' => AcademicHistory::for($profile),
            'passing' => GradeCalculator::passingGrade(),
            'institution' => Setting::get('institution.name', 'Facultad de Odontología'),
            'university' => Setting::get('institution.university', ''),
            'generatedAt' => now(),
            'generatedBy' => $request->user()->name,
        ])->render();

        return PdfRenderer::render($html, 'historial-'.$profile->registration_number.'.pdf');
    }
}
