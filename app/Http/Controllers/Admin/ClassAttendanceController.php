<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassAttendanceRecord;
use App\Models\ClassAttendanceSession;
use App\Models\ClassSection;
use App\Support\GradeAccess;
use App\Support\GradeWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Lista de asistencia de la materia: una por día de clase.
 */
class ClassAttendanceController extends Controller
{
    public function store(Request $request, ClassSection $classSection): RedirectResponse
    {
        $this->authorizeCapture($request, $classSection);

        $data = $this->validated($request, $classSection);

        DB::transaction(function () use ($data, $classSection, $request) {
            $session = $classSection->attendanceSessions()->create([
                'date' => $data['date'],
                'topic' => $data['topic'] ?? null,
                'recorded_by' => $request->user()->id,
            ]);

            $this->saveRecords($session, $data['records']);
        });

        return back()->with('success', 'Asistencia registrada.');
    }

    public function update(Request $request, ClassAttendanceSession $attendance): RedirectResponse
    {
        $section = $attendance->classSection;
        $this->authorizeCapture($request, $section);

        $data = $this->validated($request, $section, $attendance);

        DB::transaction(function () use ($data, $attendance, $request) {
            $attendance->update(['date' => $data['date'], 'topic' => $data['topic'] ?? null, 'recorded_by' => $request->user()->id]);
            $this->saveRecords($attendance, $data['records']);
        });

        return back()->with('success', 'Asistencia actualizada.');
    }

    public function destroy(Request $request, ClassAttendanceSession $attendance): RedirectResponse
    {
        $this->authorizeCapture($request, $attendance->classSection);

        $attendance->delete();

        return back()->with('success', 'Lista de asistencia eliminada.');
    }

    private function authorizeCapture(Request $request, ClassSection $section): void
    {
        GradeAccess::ensureCanCapture($request->user(), $section);
        GradeWorkflow::ensureEditable($section);
    }

    private function validated(Request $request, ClassSection $section, ?ClassAttendanceSession $session = null): array
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'topic' => ['nullable', 'string', 'max:255'],
            'records' => ['required', 'array'],
            'records.*' => ['required', Rule::in(ClassAttendanceRecord::STATUSES)],
        ]);

        // Una lista por día (whereDate: en SQLite la fecha se guarda con hora).
        $taken = $section->attendanceSessions()
            ->whereDate('date', $data['date'])
            ->when($session, fn ($q) => $q->whereKeyNot($session->id))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['date' => 'Ya hay una lista de asistencia de ese día.']);
        }

        return $data;
    }

    /** @param  array<int|string, string>  $records  course_enrollment_id => estado */
    private function saveRecords(ClassAttendanceSession $session, array $records): void
    {
        $courses = $session->classSection->courseEnrollments()->active()->pluck('id')->all();

        foreach ($records as $courseId => $status) {
            if (! in_array((int) $courseId, $courses, true)) {
                continue;
            }

            $session->records()->updateOrCreate(['course_enrollment_id' => $courseId], ['status' => $status]);
        }
    }
}
