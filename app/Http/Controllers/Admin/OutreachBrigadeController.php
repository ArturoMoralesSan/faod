<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OutreachBrigadeRequest;
use App\Models\OutreachBrigade;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Servicios extramuros: brigadas de salud bucal con la Unidad Móvil Dental.
 */
class OutreachBrigadeController extends Controller
{
    public function index(Request $request): Response
    {
        $base = OutreachBrigade::query()
            ->when($request->search, fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('title', 'like', "%{$search}%")
                ->orWhere('place', 'like', "%{$search}%")
                ->orWhere('municipality', 'like', "%{$search}%")))
            ->when($request->status, fn ($q, $status) => $q->where('status', $status))
            ->when($request->type, fn ($q, $type) => $q->where('type', $type))
            ->when($request->year, fn ($q, $year) => $q->whereYear('date', $year));

        // Totales de las brigadas realizadas con los mismos filtros.
        $totals = (clone $base)->where('status', 'realizada')
            ->selectRaw('count(*) as brigades, coalesce(sum(people_reached), 0) as people, coalesce(sum(patients_attended), 0) as patients')
            ->first();

        $brigades = $base
            ->with('coordinator.people:id,first_name,middle_name,paternal_surname,maternal_surname')
            ->withCount('students')
            // Primero las próximas (programadas), luego las más recientes.
            ->orderByRaw("CASE status WHEN 'programada' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN status = 'programada' THEN date END ASC")
            ->latest('date')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('admin/brigades/Index', [
            'brigades' => $brigades,
            'totals' => [
                'brigades' => (int) $totals->brigades,
                'people' => (int) $totals->people,
                'patients' => (int) $totals->patients,
            ],
            'filters' => $request->only('search', 'status', 'type', 'year'),
            'years' => OutreachBrigade::query()->pluck('date')->map(fn ($date) => $date->year)->unique()->sortDesc()->values(),
            ...$this->enums(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/brigades/Create', $this->formData());
    }

    public function store(OutreachBrigadeRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $brigade = DB::transaction(function () use ($data, $request) {
            $brigade = OutreachBrigade::create([...collect($data)->except('student_ids')->all(), 'created_by' => $request->user()->id]);
            $brigade->students()->sync($data['student_ids'] ?? []);

            return $brigade;
        });

        return redirect()->route('admin.brigades.show', $brigade)->with('success', 'Brigada registrada correctamente.');
    }

    public function show(OutreachBrigade $brigade): Response
    {
        $brigade->load([
            'coordinator.people:id,first_name,middle_name,paternal_surname,maternal_surname',
            'students:id,people_id,registration_number',
            'students.people:id,first_name,middle_name,paternal_surname,maternal_surname',
            'creator:id,name',
            'attachments',
        ]);

        return Inertia::render('admin/brigades/Show', [
            'brigade' => $brigade,
        ]);
    }

    public function edit(OutreachBrigade $brigade): Response
    {
        $brigade->load('students:id');

        return Inertia::render('admin/brigades/Edit', [
            'brigade' => [...$brigade->toArray(), 'student_ids' => $brigade->students->pluck('id')],
            ...$this->formData(),
        ]);
    }

    public function update(OutreachBrigadeRequest $request, OutreachBrigade $brigade): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $brigade) {
            $brigade->update(collect($data)->except('student_ids')->all());
            $brigade->students()->sync($data['student_ids'] ?? []);
        });

        return redirect()->route('admin.brigades.show', $brigade)->with('success', 'Brigada actualizada correctamente.');
    }

    public function destroy(OutreachBrigade $brigade): RedirectResponse
    {
        $brigade->delete();

        return redirect()->route('admin.brigades.index')->with('success', 'Brigada eliminada correctamente.');
    }

    private function enums(): array
    {
        return [
            'types' => OutreachBrigade::TYPES,
            'statuses' => OutreachBrigade::STATUSES,
        ];
    }

    private function formData(): array
    {
        return [
            ...$this->enums(),
            'teachers' => TeacherProfile::where('status', 'active')
                ->with('people:id,first_name,middle_name,paternal_surname,maternal_surname')
                ->get(['id', 'people_id']),
            'students' => StudentProfile::query()
                ->whereHas('enrollments', fn ($q) => $q->where('status', 'activo'))
                ->with('people:id,first_name,middle_name,paternal_surname,maternal_surname')
                ->get(['id', 'people_id', 'registration_number']),
        ];
    }
}
